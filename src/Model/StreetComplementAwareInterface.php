<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Model;

/**
 * Adresse avec complément de rue (KiosqueMag). Il part en `street2` du signataire, comme en 1.14 ;
 * sans cette interface, `street2` reçoit la société (branche `uh`).
 */
interface StreetComplementAwareInterface
{
    public function getStreetComplement(): ?string;
}
