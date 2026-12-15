<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Notify;

use Akki\SyliusSlimpayPlugin\Api\ClientFactoryInterface;
use Akki\SyliusSlimpayPlugin\Constants\Constants;
use Akki\SyliusSlimpayPlugin\Util\ResourceSerializer;
use Sylius\Bundle\PaymentBundle\Attribute\AsNotifyPaymentProvider;
use Sylius\Bundle\PaymentBundle\Provider\NotifyPaymentProviderInterface;
use Sylius\Component\Payment\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentMethodInterface;
use Sylius\Component\Core\Repository\PaymentRepositoryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Vérifie une notification Slimpay et retrouve le paiement, pour la notification standard Sylius.
 *
 * Slimpay ne signe pas ses notifications : le corps est l'ordre au format HAL, tel quel. On n'en lit
 * donc que l'identifiant, et tout le reste vient de l'API, appelée avec les identifiants de la
 * passerelle : ordre relu par `search-order-by-id`, mandat suivi depuis l'ordre relu. Le contrôleur
 * 1.14 suivait au contraire le lien `get-mandate` du corps reçu, ce qui envoyait le jeton OAuth à
 * l'URL choisie par l'expéditeur.
 *
 * Le paiement est retrouvé par la RUM, comme en 1.14 (`p.mandateReference = :reference`) : elle
 * commence par l'identifiant du paiement (`{id}_{date}`). Il doit porter cet ordre dans ses
 * `details` et appartenir à la méthode notifiée, faute de quoi la notification est refusée.
 */
#[AsNotifyPaymentProvider]
final readonly class SlimpayNotifyPaymentProvider implements NotifyPaymentProviderInterface
{
    /** @param PaymentRepositoryInterface<\Sylius\Component\Core\Model\PaymentInterface> $paymentRepository */
    public function __construct(
        private ClientFactoryInterface $clientFactory,
        #[Autowire(service: 'sylius.repository.payment')]
        private PaymentRepositoryInterface $paymentRepository,
    ) {
    }

    public function supports(Request $request, PaymentMethodInterface $paymentMethod): bool
    {
        return Constants::FACTORY_NAME === $paymentMethod->getGatewayConfig()?->getFactoryName();
    }

    public function getPayment(Request $request, PaymentMethodInterface $paymentMethod): PaymentInterface
    {
        $orderId = json_decode($request->getContent(), true)['id'] ?? null;
        // L'identifiant est injecté dans l'URL de l'API : rien d'autre qu'un identifiant Slimpay.
        if (false === is_string($orderId) || 1 !== preg_match('/^[A-Za-z0-9-]{1,64}$/', $orderId)) {
            throw new BadRequestHttpException('Slimpay notification without a valid order id.');
        }

        $api = $this->clientFactory->createFromPaymentMethod($paymentMethod);
        $order = $api->getOrder($orderId);
        if (Constants::ORDER_STATE_COMPLETE !== ($order->getState()['state'] ?? null)) {
            throw new BadRequestHttpException(sprintf('Slimpay order "%s" is not completed.', $orderId));
        }

        $mandate = $api->getOrderPaymentReference($order, Constants::FOLLOW_GET_MANDATE);
        $mandateReference = (string) ($mandate->getState()['reference'] ?? '');
        $paymentId = strstr($mandateReference, '_', true);
        if (false === $paymentId || false === ctype_digit($paymentId)) {
            throw new NotFoundHttpException(sprintf('Payments not found for this reference : "%s" !', $mandateReference));
        }

        $payment = $this->paymentRepository->find((int) $paymentId);
        if (null === $payment || false === $this->belongsTo($payment, $paymentMethod, $orderId)) {
            throw new NotFoundHttpException(sprintf('Payments not found for this reference : "%s" !', $mandateReference));
        }

        return $payment;
    }

    private function belongsTo(PaymentInterface $payment, PaymentMethodInterface $paymentMethod, string $orderId): bool
    {
        if ($payment->getMethod()?->getCode() !== $paymentMethod->getCode()) {
            return false;
        }

        $serializedOrder = $payment->getDetails()['order'] ?? null;
        if (false === is_string($serializedOrder)) {
            return false;
        }

        return $orderId === (ResourceSerializer::unserializeResource($serializedOrder)->getState()['id'] ?? null);
    }
}
