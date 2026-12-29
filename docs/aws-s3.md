# Аватарки: SeaweedFS сейчас, AWS S3 потом

**Шаги для AWS не проверялись на настоящем AWS.** Проверено только на SeaweedFS. Утверждения об AWS сверены с документацией 2026-12-29 (ссылки в конце), остальное помечено «не проверено».

## Как устроено сейчас

- Файлы лежат в SeaweedFS (сервис `s3`), приложение работает с ним через S3 API: диск `s3` в `config/filesystems.php`, пакет `league/flysystem-aws-s3-v3`.
- В `users.avatar` хранится путь `images/avatars/<имя>`, а не URL. Встроенные картинки хранятся как `/images/…`. URL строит `Avatar::getUrl()` из `AWS_URL`.
- Браузер получает файл по адресу `/storage/images/avatars/…`: nginx проксирует его в бакет.
- Бакеты и политику «читать объекты может любой» создаёт `s3-init` (`deploy/docker/s3/init.sh`). Запись и список доступны только с ключом.

| Среда | Бакет |
|---|---|
| локальная | `social-avatars` |
| тесты | `social-avatars-test` |
| e2e | `social-avatars-e2e` |

Имя локального бакета указано ещё и в `deploy/docker/nginx/site.conf`.

Ограничения локальной среды:
- Ключи `S3_ADMIN_*` через `.env` видны и другим контейнерам. Приложение их не использует.
- Внутренние порты SeaweedFS (8888, 9333) не публикуются, но соседним контейнерам доступны. Возможно, через них можно обойти права S3 (не проверено).

## Сколько стоит AWS

- **Free plan:** списаний нет, $100 кредитов сразу и ещё до $100 за задания. План заканчивается через 6 месяцев или вместе с кредитами, аккаунт закрывается автоматически. Данные хранятся ещё 90 дней.
- Вступление в AWS Organizations или настройка Control Tower автоматически переводит на платный план.
- Бессрочного бесплатного S3 не найдено. На платном плане использование сверх кредитов и бесплатных лимитов оплачивается.
- **CloudFront:** тариф «Free» за $0 в месяц (flat-rate) недоступен аккаунтам на Free plan. Перед этим шагом перепроверьте, входит ли обычный CloudFront в ваш план.

## Переход

### 1. Бакет

Создайте обычный бакет. Настройки по умолчанию подходят: Block Public Access включён, ACL отключены. Публичную политику из `init.sh` не переносите: читать файлы будет только CloudFront.

С отключёнными ACL бакет принимает запись без ACL или с `bucket-owner-full-control`, остальное отклоняет с ошибкой `AccessControlListNotSupported`. Поэтому в `config/filesystems.php` задан этот ACL: без него Flysystem отправляет `private`.

### 2. Пользователь IAM

Отдельный пользователь для приложения, только с этими правами:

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

`s3:ListBucket` нужен и для проверки существования файла: без него S3 отвечает на запрос отсутствующего объекта 403, а не 404.

### 3. CloudFront

1. Создайте distribution с этим бакетом в качестве origin. Нужен обычный бакет, не website endpoint.
2. Разрешите distribution читать бакет:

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

   Такая политика не считается публичной, Block Public Access можно не отключать.
3. Создайте Origin access control (OAC) с настройкой «Sign requests» и подключите его к origin.

`Cache-Control` хранится в самих объектах, отдельно настраивать его не нужно.

### 4. Ключи для копирования

Сохраните ключи AWS в профиль: `aws configure --profile social`. Без AWS CLI на компьютере: `docker run --rm -it -v "$HOME/.aws:/root/.aws" amazon/aws-cli:2.44.9 configure --profile social` (файлы будут принадлежать root). Не экспортируйте их в shell: переменные shell важнее `.env`, и docker-compose подставит их в настройки SeaweedFS.

### 5. Копирование файлов

Сначала из SeaweedFS в локальный каталог, затем в AWS:

```bash
docker-compose run --rm -v "$PWD/storage/app/s3-export:/export" --entrypoint aws s3-init \
  s3 sync s3://social-avatars /export

docker run --rm -v "$HOME/.aws:/root/.aws:ro" -v "$PWD/storage/app/s3-export:/export:ro" amazon/aws-cli:2.44.9 \
  --profile social s3 sync /export s3://BUCKET --cache-control "public, max-age=2592000"
```

`Cache-Control` при копировании через диск теряется, поэтому задаётся заново. `Content-Type` утилита определяет по расширению. Первая команда проверена на тестовом бакете, вторая не проверена.

### 6. Настройки приложения

| Ключ | Значение |
|---|---|
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` | ключи пользователя IAM |
| `AWS_DEFAULT_REGION` | регион бакета |
| `AWS_BUCKET` | имя бакета |
| `AWS_ENDPOINT` | пусто: SDK сам выберет адрес AWS (проверено на установленной версии) |
| `AWS_USE_PATH_STYLE_ENDPOINT` | `false` |
| `AWS_URL` | `https://<домен CloudFront>`, обязательно: с пустым значением URL будут неверными |

После смены настроек повторите обе команды шага 5: они докопируют аватарки, загруженные за время перехода.

Код и база не меняются. Запросы к `/storage/` и сервис `s3` приложению больше не нужны.

Делайте это в `.env` отдельной среды, а не в локальном. Тесты, e2e и сам SeaweedFS берут ключи из того же `.env`: после замены тесты обратятся к AWS, а не к локальному хранилищу.

### 7. Проверка

- Загрузите аватарку: файл появился в бакете, старый удалён.
- URL в ответе API начинается с адреса CloudFront и открывается.
- Прямой адрес объекта в S3 без подписи отвечает 403.

## Отличия AWS от SeaweedFS

- Анонимный запрос отсутствующего объекта: SeaweedFS отвечает 404. S3 без права `s3:ListBucket` отвечает 403, поэтому и CloudFront, скорее всего, вернёт 403 (не проверено).
- Запрос «папки» `images/avatars/`: SeaweedFS отвечает 200 с пустым телом. В nginx это закрыто: отдаются только файлы.

## Источники

- [Планы Free Tier](https://docs.aws.amazon.com/awsaccountbilling/latest/aboutv2/free-tier-plans.html)
- [Тарифы CloudFront flat-rate](https://docs.aws.amazon.com/PricingPlanManager/latest/UserGuide/plans.html)
- [Object Ownership и ACL](https://docs.aws.amazon.com/AmazonS3/latest/userguide/about-object-ownership.html)
- [Block Public Access](https://docs.aws.amazon.com/AmazonS3/latest/userguide/access-control-block-public-access.html)
- [OAC для S3](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/private-content-restricting-access-to-s3.html)
- [GetObject](https://docs.aws.amazon.com/AmazonS3/latest/API/API_GetObject.html), [PutObject](https://docs.aws.amazon.com/AmazonS3/latest/API/API_PutObject.html)
- [aws s3 sync](https://docs.aws.amazon.com/cli/latest/reference/s3/sync.html)
