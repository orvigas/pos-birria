<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class GenerateVapidKeysCommand extends Command
{
    protected $signature = 'pos:vapid-keys';

    protected $description = 'Genera un par de llaves VAPID (pública y privada) para Web Push sin servicios de terceros.';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();

        $this->info('Agrega estas variables a tu archivo .env:');
        $this->line('');
        $this->line('VAPID_SUBJECT=mailto:admin@birriaelmuneco.com');
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
        $this->line('');

        return self::SUCCESS;
    }
}
