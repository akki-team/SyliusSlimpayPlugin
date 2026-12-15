<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Model;

/**
 * Commande qui force l'URL d'abandon du mandat (`Order::getCancelUrl()` de KiosqueMag, posée par le
 * changement d'IBAN de l'espace client). Renseignée, elle part en `failureUrl` et `cancelUrl`, et
 * l'URL de retour en `successUrl`, comme en 1.14.
 */
interface CancelUrlAwareInterface
{
    public function getCancelUrl(): ?string;
}
