# Avatars: SeaweedFS now, AWS S3 later

**The AWS steps have not been tested on real AWS.** Only SeaweedFS was tested. The statements about AWS were checked against its documentation on 2026-12-29 (links at the end); anything else is marked "not tested".

## How it works now

- The files are in SeaweedFS (service `s3`). The application uses it through the S3 API: disk `s3` in `config/filesystems.php`, package `league/flysystem-aws-s3-v3`.
- `users.avatar` holds the path `images/avatars/<name>`, not a URL. Built-in images are stored as `/images/…`. `Avatar::getUrl()` builds the URL from `AWS_URL`.
- The browser gets a file at `/storage/images/avatars/…`: nginx proxies it to the bucket.
- `s3-init` (`deploy/docker/s3/init.sh`) creates the buckets and the policy "anyone can read objects". Writing and listing need a key.

| Environment | Bucket |
|---|---|
| local | `social-avatars` |
| tests | `social-avatars-test` |
| e2e | `social-avatars-e2e` |

The name of the local bucket is also set in `deploy/docker/nginx/site.conf`.

Limits of the local environment:
- The `S3_ADMIN_*` keys are visible to other containers through `.env`. The application does not use them.
- The internal SeaweedFS ports (8888, 9333) are not published, but neighbouring containers can reach them. It may be possible to bypass the S3 permissions through them (not tested).

## What AWS costs

- **Free plan:** no charges, $100 of credits at once and up to $100 more for completing tasks. The plan ends after 6 months or when the credits run out, and the account is closed automatically. The data is kept for another 90 days.
- Joining AWS Organizations or setting up Control Tower moves the account to the paid plan automatically.
- No free S3 without an end date was found. On the paid plan, usage above the credits and free limits is charged.
- **CloudFront:** the "Free" flat-rate plan at $0 a month is not available to accounts on the Free plan. Before this step, check again whether regular CloudFront is included in your plan.

## Moving

### 1. Bucket

Create a general purpose bucket. The default settings are fine: Block Public Access is on, ACLs are disabled. Do not copy the public policy from `init.sh`: only CloudFront will read the files.

With ACLs disabled, a bucket accepts writes without an ACL or with `bucket-owner-full-control`, and rejects others with the error `AccessControlListNotSupported`. That is why `config/filesystems.php` sets this ACL: without it Flysystem sends `private`.

### 2. IAM user

A separate user for the application, with these permissions only:

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Effect": "Allow",
      "Action": ["s3:GetObject", "s3:PutObject", "s3:PutObjectAcl", "s3:DeleteObject"],
      "Resource": "arn:aws:s3:::BUCKET/images/avatars/*"
    },
    {
      "Effect": "Allow",
      "Action": "s3:ListBucket",
      "Resource": "arn:aws:s3:::BUCKET"
    }
  ]
}
```

`s3:ListBucket` is also needed to check that a file exists: without it S3 answers a request for a missing object with 403, not 404.

### 3. CloudFront

1. Create a distribution with this bucket as the origin. Use the regular bucket, not the website endpoint.
2. Allow the distribution to read the bucket:

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [{
       "Sid": "AllowCloudFrontServicePrincipalReadOnly",
       "Effect": "Allow",
       "Principal": {"Service": "cloudfront.amazonaws.com"},
       "Action": "s3:GetObject",
       "Resource": "arn:aws:s3:::BUCKET/*",
       "Condition": {"StringEquals": {"AWS:SourceArn": "arn:aws:cloudfront::ACCOUNT_ID:distribution/DISTRIBUTION_ID"}}
     }]
   }
   ```

   Such a policy is not considered public, so Block Public Access can stay on.
3. Create an Origin access control (OAC) with the "Sign requests" setting and attach it to the origin.

`Cache-Control` is stored in the objects themselves, so it needs no separate setup.

### 4. Keys for copying

Save the AWS keys to a profile: `aws configure --profile social`. Without the AWS CLI on the computer: `docker run --rm -it -v "$HOME/.aws:/root/.aws" amazon/aws-cli:2.44.9 configure --profile social` (the files will belong to root). Do not export the keys to the shell: shell variables take priority over `.env`, and docker-compose would put them into the SeaweedFS settings.

### 5. Copying the files

First from SeaweedFS to a local directory, then to AWS:

```bash
docker-compose run --rm -v "$PWD/storage/app/s3-export:/export" --entrypoint aws s3-init \
  s3 sync s3://social-avatars /export

docker run --rm -v "$HOME/.aws:/root/.aws:ro" -v "$PWD/storage/app/s3-export:/export:ro" amazon/aws-cli:2.44.9 \
  --profile social s3 sync /export s3://BUCKET --cache-control "public, max-age=2592000"
```

`Cache-Control` is lost when copying through the disk, so it is set again. The tool detects `Content-Type` from the file extension. The first command was tested on the test bucket, the second was not tested.

### 6. Application settings

| Key | Value |
|---|---|
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` | keys of the IAM user |
| `AWS_DEFAULT_REGION` | region of the bucket |
| `AWS_BUCKET` | name of the bucket |
| `AWS_ENDPOINT` | empty: the SDK chooses the AWS address itself (tested on the installed version) |
| `AWS_USE_PATH_STYLE_ENDPOINT` | `false` |
| `AWS_URL` | `https://<CloudFront domain>`, required: with an empty value the URLs will be wrong |

After changing the settings, repeat both commands of step 5: they copy the avatars uploaded during the move.

The code and the database do not change. The application no longer needs requests to `/storage/` or the `s3` service.

Do this in the `.env` of a separate environment, not the local one. The tests, e2e and SeaweedFS itself take the keys from the same `.env`: after the change the tests would go to AWS instead of the local storage.

### 7. Checking

- Upload an avatar: the file appeared in the bucket, the old one was deleted.
- The URL in the API response starts with the CloudFront address and opens.
- The direct address of the object in S3 answers 403 without a signature.

## How AWS differs from SeaweedFS

- An anonymous request for a missing object: SeaweedFS answers 404. S3 without the `s3:ListBucket` permission answers 403, so CloudFront will most likely return 403 too (not tested).
- A request for the "folder" `images/avatars/`: SeaweedFS answers 200 with an empty body. nginx blocks this: only files are served.

## Sources

- [Free Tier plans](https://docs.aws.amazon.com/awsaccountbilling/latest/aboutv2/free-tier-plans.html)
- [CloudFront flat-rate plans](https://docs.aws.amazon.com/PricingPlanManager/latest/UserGuide/plans.html)
- [Object Ownership and ACLs](https://docs.aws.amazon.com/AmazonS3/latest/userguide/about-object-ownership.html)
- [Block Public Access](https://docs.aws.amazon.com/AmazonS3/latest/userguide/access-control-block-public-access.html)
- [OAC for S3](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/private-content-restricting-access-to-s3.html)
- [GetObject](https://docs.aws.amazon.com/AmazonS3/latest/API/API_GetObject.html), [PutObject](https://docs.aws.amazon.com/AmazonS3/latest/API/API_PutObject.html)
- [aws s3 sync](https://docs.aws.amazon.com/cli/latest/reference/s3/sync.html)
