<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Model;

/**
 * Paiement qui porte la RUM fabriquée par le site (`{id du paiement}_{AAAA_MM_JJ_HH_MM_SS}`).
 *
 * Opt-in : sans cette interface, aucune référence n'est envoyée et Slimpay fabrique la sienne
 * (comportement de la branche `uh`). KiosqueMag l'implémente déjà (`sylius_payment.mandate_reference`).
 */
interface MandateReferenceAwareInterface
{
    public function getMandateReference(): ?string;

    /** Sans type de retour : le setter de KiosqueMag rend le paiement. */
    public function setMandateReference(?string $mandateReference);
}
