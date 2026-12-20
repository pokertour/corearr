<?php

namespace App\Console\Commands;

use App\Support\Logivelle;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('logivelle:test')]
#[Description('Send the Logivelle connection test event to every configured stream')]
class LogivelleTest extends Command
{
    public function handle(): int
    {
        if (! config('services.logivelle.url')) {
            $this->error('LOGIVELLE_URL is not set.');

            return self::FAILURE;
        }

        $streams = array_filter((array) config('services.logivelle.keys'));

        if ($streams === []) {
            $this->error('No stream key is set (LOGIVELLE_KEY, LOGIVELLE_KEY_APP or LOGIVELLE_KEY_SECURITY).');

            return self::FAILURE;
        }

        $failed = false;

        foreach ($streams as $stream => $key) {
            $sent = Logivelle::send(Logivelle::TEST_MESSAGE, 'info', key: $key);
            $failed = $failed || ! $sent;

            $sent
                ? $this->info("✓ Test event accepted by Logivelle for the \"$stream\" stream.")
                : $this->error("✗ The \"$stream\" stream did not accept the test event (check the URL, the key and the network).");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
