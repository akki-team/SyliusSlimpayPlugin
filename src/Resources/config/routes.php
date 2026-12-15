<?php

declare(strict_types=1);

use Akki\SyliusSlimpayPlugin\Controller\NotifyAction;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

// Chemin du greffon Payum (`km_sylius_payum_slimpay_notify`), jamais importé dans KiosqueMag.
// `{code}` vaut `slimpay` par défaut, le code en dur du contrôleur 1.14 ; un site à plusieurs
// créanciers déclare `/slimpay/notify/<code>` chez Slimpay pour chacun.
return static function (RoutingConfigurator $routes): void {
    $routes->add('akki_sylius_slimpay_notify', '/slimpay/notify/{code}')
        ->controller(NotifyAction::class)
        ->defaults(['code' => 'slimpay'])
        ->methods(['POST'])
    ;
};
