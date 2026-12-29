<?php

declare(strict_types=1);

namespace App\Console\Commands\Avatars;

use App\Helpers\User\Avatar;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;

class Upload extends Command
{
    private const string COPIED = 'copied';
    private const string PRESENT = 'present';
    private const string MISSING = 'missing';

    protected $signature = 'avatars:upload';

    protected $description = 'Copy the avatars used in the database from the local disk to the S3 bucket.';

    public function handle(): int
    {
        // named explicitly: the command also runs before FILESYSTEM_DRIVER is switched to s3
        $local = Storage::disk('public');
        $bucket = Storage::disk('s3');
        $totals = [self::COPIED => 0, self::PRESENT => 0, self::MISSING => 0];

        // both the old URLs and the new paths
        $users = User::withTrashed()->where('avatar', 'like', '%' . Avatar::getAvatarRelativePath() . '/%')->orderBy('id')->get(['id', 'avatar']);
        foreach ($users as $user) {
            ++$totals[$this->upload($local, $bucket, \basename($user->avatar))];
        }

        $this->info("Copied: {$totals[self::COPIED]}, already in the bucket: {$totals[self::PRESENT]}, missing: {$totals[self::MISSING]}.");

        return $totals[self::MISSING] === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return self::COPIED|self::PRESENT|self::MISSING
     */
    private function upload(Filesystem $local, Filesystem $bucket, string $filename): string
    {
        $path = Avatar::getAvatarRelativePath($filename);
        // names are random, so the same name means the same content
        if ($bucket->exists($path)) {
            return self::PRESENT;
        }

        if (!$local->exists($path)) {
            $this->warn("Missing: {$path}");

            return self::MISSING;
        }

        if ($bucket->putFileAs(Avatar::getAvatarRelativePath(), new File($local->path($path)), $filename) === false) {
            throw new \RuntimeException("Failed to upload {$path}, run the command again");
        }

        return self::COPIED;
    }
}
