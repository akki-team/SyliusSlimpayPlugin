<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\CommandHandler;

use Akki\SyliusSlimpayPlugin\Api\ClientFactoryInterface;
use Akki\SyliusSlimpayPlugin\Command\RefundPaymentRequest;
use Akki\SyliusSlimpayPlugin\Constants\Constants;
use Akki\SyliusSlimpayPlugin\Model\MandateReferenceAwareInterface;
use Akki\SyliusSlimpayPlugin\Util\ResourceSerializer;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Bundle\PaymentBundle\Provider\PaymentRequestProviderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Payment\PaymentRequestTransitions;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Rembourse le paiement par un virement SEPA (`create-payouts`) sur le mandat signé.
 *
 * Reprend `RefundAction` (Payum) de KiosqueMag 1.14 : remboursement total, référence
 * référence configurable (`refund_reference` de la passerelle, `Refund N°{numéro}` par défaut), schéma `SEPA.CREDIT_TRANSFER`, libellé et date d'exécution lus
 * dans les `details`, virement rangé dans `details.payment`. Un écart, voulu : le montant part en
 * euros (`amount / 100`, comme le prélèvement de `signMandate()`), là où 1.14 envoyait des centimes,
 * soit cent fois la somme.
 *
 * Aucune transition de paiement ici : en 1.14 le remboursement était déclenché par la transition
 * `refund` elle-même (rappel `refund_order`), et c'est au projet de créer cette demande au même
 * endroit. Une erreur de l'API remonte et interrompt donc la transition, comme avant.
 */
#[AsMessageHandler(bus: 'sylius.payment_request.command_bus')]
final readonly class RefundPaymentRequestHandler
{
    /** Référence du virement si la passerelle n'en configure pas (`%s` = numéro de commande). */
    public const DEFAULT_REFUND_REFERENCE = 'Refund N°%s';

    public function __construct(
        private PaymentRequestProviderInterface $paymentRequestProvider,
        private ClientFactoryInterface $clientFactory,
        private StateMachineInterface $stateMachine,
    ) {
    }

    public function __invoke(RefundPaymentRequest $refundPaymentRequest): void
    {
        $paymentRequest = $this->paymentRequestProvider->provide($refundPaymentRequest);

        /** @var PaymentInterface $payment */
        $payment = $paymentRequest->getPayment();
        $details = $payment->getDetails();

        $mandateReference = $this->provideMandateReference($payment, $details);
        if (null === $mandateReference) {
            throw new \LogicException(sprintf('Slimpay refund: payment %s has no mandate reference.', (string) $payment->getId()));
        }

        $refundReference = $paymentRequest->getMethod()->getGatewayConfig()?->getConfig()['refund_reference'] ?? '';
        if ('' === $refundReference) {
            $refundReference = self::DEFAULT_REFUND_REFERENCE;
        }

        $payout = $this->clientFactory->createFromPaymentMethod($paymentRequest->getMethod())->refundPayment(
            Constants::PAYMENT_SCHEME_SEPA_CREDIT_TRANSFER,
            $mandateReference,
            [
                'reference' => sprintf($refundReference, (string) $payment->getOrder()?->getNumber()),
                'amount' => (int) $payment->getAmount() / 100,
                'currency' => $payment->getCurrencyCode(),
                'scheme' => Constants::PAYMENT_SCHEME_SEPA_CREDIT_TRANSFER,
                'label' => $details['label'] ?? null,
                'executionDate' => $details['execution_date'] ?? null,
            ],
        );

        $details['payment'] = ResourceSerializer::serializeResource($payout);
        $payment->setDetails($details);

        $this->stateMachine->apply($paymentRequest, PaymentRequestTransitions::GRAPH, PaymentRequestTransitions::TRANSITION_COMPLETE);
    }

    /**
     * `details.mandate_reference` en priorité, comme 1.14. À défaut, la colonne du paiement : les
     * mandats du cadre intégré 1.14 (`SlimpayService::getIframe()`) n'ont la RUM que là.
     *
     * @param array<string, mixed> $details
     */
    private function provideMandateReference(PaymentInterface $payment, array $details): ?string
    {
        $mandateReference = $details['mandate_reference'] ?? null;
        if (is_string($mandateReference) && '' !== $mandateReference) {
            return $mandateReference;
        }

        if (false === $payment instanceof MandateReferenceAwareInterface) {
            return null;
        }

        $mandateReference = $payment->getMandateReference();

        return null === $mandateReference || '' === $mandateReference ? null : $mandateReference;
    }
}
