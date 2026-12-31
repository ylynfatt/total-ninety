<?php

namespace App\Domain\Teams;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Where team badges live. Every read and write goes through the configured
 * disk, so moving uploads to object storage is a FILESYSTEM_DISK change and
 * not a code change.
 */
class TeamLogoStorage
{
    private const DIRECTORY = 'team-logos';

    public function disk(): string
    {
        return config('teams.logo_disk');
    }

    /** Store an upload and return the path to record against the team. */
    public function put(UploadedFile $file): string
    {
        return $file->store(self::DIRECTORY, $this->disk());
    }

    /** Remove a stored badge, tolerating a path that is already gone. */
    public function discard(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        Storage::disk($this->disk())->delete($path);
    }

    /** Public URL for a stored badge, or null when the team has none. */
    public function url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        $url = Storage::disk($this->disk())->url($path);

        // A local disk is served by this app, and its URL is built from
        // APP_URL. Keep it host-relative so the crest still loads when the
        // app is reached on another hostname or port than APP_URL names.
        // Object storage lives elsewhere, so that URL stays absolute.
        if (config("filesystems.disks.{$this->disk()}.driver") === 'local') {
            return parse_url($url, PHP_URL_PATH) ?: $url;
        }

        return $url;
    }
}
