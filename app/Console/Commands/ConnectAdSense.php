<?php

namespace App\Console\Commands;

use App\Models\GoogleAdSetting;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('adsense:connect')]
#[Description('Replace the stored AdSense publisher id and ads.txt with the built-in publisher')]
class ConnectAdSense extends Command
{
    /**
     * Write config/adsense.php into the database so the live site uses that publisher even if an older id was stored.
     */
    public function handle(): int
    {
        $clientId = GoogleAdSetting::fallbackClientId();
        $adsTxt = trim((string) config('adsense.ads_txt'));

        if ($clientId === '' || $adsTxt === '') {
            $this->error('config/adsense.php needs a ca-pub- publisher id and an ads.txt line.');

            return self::FAILURE;
        }

        $settings = GoogleAdSetting::current();
        $settings->fill([
            'adsense_client_id' => $clientId,
            'ads_txt' => $adsTxt,
        ])->save();

        $this->info("Stored AdSense publisher {$clientId}.");
        $this->line($adsTxt);

        return self::SUCCESS;
    }
}
