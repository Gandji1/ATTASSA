<?php
namespace App\Console\Commands;

use App\Services\MarketplaceOrderService;
use Illuminate\Console\Command;

class SettleMarketplaceOrders extends Command
{
    protected $signature = 'marketplace:settle-orders';
    protected $description = 'Libère les ventes sécurisées remises depuis assez longtemps, rembourse celles jamais remises, rappelle les vendeurs';

    public function handle(MarketplaceOrderService $service): int
    {
        $r = $service->settleDue();
        $this->info("Libérées : {$r['released']} · remboursées : {$r['refunded']} · rappels : {$r['reminded']}");
        return self::SUCCESS;
    }
}
