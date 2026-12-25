<?php

namespace App\Console\Commands;

use App\Services\OwnerMail;
use Illuminate\Console\Command;

/** Tells the owner what changed once a release is live. The texts are in config/releases.php. */
class OwnerReleases extends Command
{
    protected $signature = 'owner:releases';

    protected $description = 'Mail the owner about improvements that are live and were not mailed yet';

    public function handle(): int
    {
        $releases = collect(config('releases'));
        $keys = OwnerMail::enabled() ? OwnerMail::unsent($releases->keys()->map(fn ($id) => "release-$id")->all()) : [];
        if ($keys === []) {
            return self::SUCCESS;
        }
        $new = $releases->filter(fn ($release, $id) => in_array("release-$id", $keys, true));
        $text = $new->map(fn ($release) => $release['title']."\n".implode("\n", array_map(fn ($item) => '- '.$item, $release['items'])))->join("\n\n");
        OwnerMail::once($keys, 'Numico is verbeterd: '.$new->last()['title'], "Goed nieuws, dit staat nu live:\n\n$text\n\nWerkt er iets niet zoals je verwacht? Laat het nakijken voordat je klanten het merken.\n\nNumico\n");

        return self::SUCCESS;
    }
}
