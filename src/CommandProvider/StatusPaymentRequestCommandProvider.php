<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\CommandProvider;

use Akki\SyliusSlimpayPlugin\Command\StatusPaymentRequest;
use Sylius\Bundle\PaymentBundle\CommandProvider\PaymentRequestCommandProviderInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;

/**
 * Statut au retour du client, et notification serveur une fois vérifiée par
 * `SlimpayNotifyPaymentProvider` : en 1.14, `Notify` ne faisait que `Sync` puis la mise à jour
 * d'état de Sylius, soit exactement la relecture du statut.
 */
final class StatusPaymentRequestCommandProvider implements PaymentRequestCommandProviderInterface
{
    private const ACTIONS = [PaymentRequestInterface::ACTION_STATUS, PaymentRequestInterface::ACTION_NOTIFY];

    public function supports(PaymentRequestInterface $paymentRequest): bool
    {
        return in_array($paymentRequest->getAction(), self::ACTIONS, true);
    }

    public function provide(PaymentRequestInterface $paymentRequest): object
    {
        return new StatusPaymentRequest($paymentRequest->getId());
    }
}
