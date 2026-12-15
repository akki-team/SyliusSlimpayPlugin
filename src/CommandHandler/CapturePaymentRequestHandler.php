<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\CommandHandler;

use Akki\SyliusSlimpayPlugin\Api\ClientFactoryInterface;
use Akki\SyliusSlimpayPlugin\Command\CapturePaymentRequest;
use Akki\SyliusSlimpayPlugin\Constants\Constants;
use Akki\SyliusSlimpayPlugin\Model\MandateReferenceAwareInterface;
use Akki\SyliusSlimpayPlugin\Provider\MandateFieldsProviderInterface;
use Akki\SyliusSlimpayPlugin\Provider\PaymentDetailsProviderInterface;
use Akki\SyliusSlimpayPlugin\Util\ResourceSerializer;
use Psr\Clock\ClockInterface;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Bundle\CoreBundle\OrderPay\Provider\UrlProviderInterface;
use Sylius\Bundle\PaymentBundle\Provider\PaymentRequestProviderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Sylius\Component\Payment\PaymentRequestTransitions;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Ouvre la souscription Slimpay et rend de quoi y envoyer le client : l'URL (`redirect') ou le
 * cadre HTML (`iframeembedded', `iframepopin').
 *
 * Remplace l'enchainement Payum `CaptureAction' -> `SignMandateAction' -> `CheckoutRedirectAction'
 * / `CheckoutIframeAction', qui communiquait par un modele tableau mute de proche en proche et
 * signalait la sortie en levant une exception. Ici la sortie passe par `setResponseData()', et
 * c'est le fournisseur de reponse HTTP qui la rend -- la voie prescrite par Sylius.
 *
 * Reprises de KiosqueMag 1.14 (`SyliusConvertAction', `SignMandateAction', `SlimpayService') :
 *   - RUM `{id du paiement}_{AAAA_MM_JJ_HH_MM_SS}', fabriquee une seule fois par paiement, si le
 *     paiement implemente MandateReferenceAwareInterface ;
 *   - `Order::getCancelUrl()' envoyee en `failureUrl'/`cancelUrl' (changement d'IBAN) ;
 *   - `return_url' de la charge utile, pour le cadre integre du composant `SlimpayIframe' qui
 *     revient sur sa propre route plutot que sur `/pay/{hash}'.
 */
#[AsMessageHandler(bus: 'sylius.payment_request.command_bus')]
final readonly class CapturePaymentRequestHandler
{
    private const IFRAME_MODES = [Constants::CHECKOUT_MODE_IFRAME_EMBADDED, Constants::CHECKOUT_MODE_IFRAME_POPIN];

    public function __construct(
        private PaymentRequestProviderInterface $paymentRequestProvider,
        private ClientFactoryInterface $clientFactory,
        private MandateFieldsProviderInterface $mandateFieldsProvider,
        private PaymentDetailsProviderInterface $paymentDetailsProvider,
        private UrlProviderInterface $payUrlProvider,
        private StateMachineInterface $stateMachine,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(CapturePaymentRequest $capturePaymentRequest): void
    {
        $paymentRequest = $this->paymentRequestProvider->provide($capturePaymentRequest);

        if (PaymentRequestInterface::STATE_PROCESSING === $paymentRequest->getState()) {
            return;
        }

        /** @var PaymentInterface $payment */
        $payment = $paymentRequest->getPayment();
        $api = $this->clientFactory->createFromPaymentMethod($paymentRequest->getMethod());

        $details = $payment->getDetails();
        $scheme = $details['payment_scheme'] ?? Constants::PAYMENT_SCHEME_SEPA_DIRECT_DEBIT_CORE;
        $checkoutMode = $details['checkout_mode'] ?? $api->getDefaultCheckoutMode();
        $this->assertCheckoutModeIsSupported($checkoutMode);

        $subscriberReference = $this->mandateFieldsProvider->provideSubscriberReference($payment);
        $payload = $paymentRequest->getPayload();
        $returnUrl = is_array($payload) && is_string($payload['return_url'] ?? null)
            ? $payload['return_url']
            : $this->payUrlProvider->getUrl($paymentRequest, UrlGeneratorInterface::ABSOLUTE_URL);

        $details = array_merge($details, $this->paymentDetailsProvider->provide($payment, $scheme, $returnUrl));
        $mandateReference = $this->provideMandateReference($payment, $details);
        if (null !== $mandateReference) {
            $details['mandate_reference'] = $mandateReference;
        }

        if (Constants::PAYMENT_SCHEME_CARD === $scheme) {
            $order = $api->setUpCardAlias($subscriberReference);
        } else {
            $champs = $this->mandateFieldsProvider->provide($payment);
            $this->assertMandateFieldsAreComplete($subscriberReference, $champs);

            $order = $api->signMandate(
                $subscriberReference,
                $scheme,
                $champs,
                $returnUrl,
                0,
                (string) $payment->getCurrencyCode(),
                $mandateReference,
                $details['cancel_url'] ?? null,
            );
        }

        $details['checkout_mode'] = $checkoutMode;
        $details['order'] = ResourceSerializer::serializeResource($order);
        $payment->setDetails($details);

        $paymentRequest->setResponseData(Constants::CHECKOUT_MODE_REDIRECT === $checkoutMode
            ? ['url' => $api->getCheckoutRedirect($order)]
            : ['iframe' => $api->getCheckoutIframe($order, $checkoutMode)]);

        $this->stateMachine->apply(
            $paymentRequest,
            PaymentRequestTransitions::GRAPH,
            PaymentRequestTransitions::TRANSITION_PROCESS,
        );
    }

    /**
     * Une RUM deja posee est reprise, comme `SyliusConvertAction' qui ne la fabriquait que si
     * `payment_reference' manquait.
     *
     * @param array<string, mixed> $details
     */
    private function provideMandateReference(PaymentInterface $payment, array $details): ?string
    {
        if (false === $payment instanceof MandateReferenceAwareInterface) {
            return null;
        }

        $mandateReference = $details['mandate_reference']
            ?? sprintf('%s_%s', (string) $payment->getId(), $this->clock->now()->format('Y_m_d_H_i_s'));
        $payment->setMandateReference($mandateReference);

        return $mandateReference;
    }

    /** Verifie avant d'ouvrir l'ordre chez Slimpay : un mode inconnu n'y laisse pas d'ordre orphelin. */
    private function assertCheckoutModeIsSupported(mixed $checkoutMode): void
    {
        if (Constants::CHECKOUT_MODE_REDIRECT === $checkoutMode) {
            return;
        }

        if (in_array($checkoutMode, self::IFRAME_MODES, true)) {
            return;
        }

        throw new \LogicException(sprintf('Slimpay checkout mode "%s" is not supported.', (string) $checkoutMode));
    }

    /**
     * Meme garde que `SignMandateAction' sous Payum : elle validait ces champs avant l'appel.
     * Sans elle, un champ vide ressort en 400 depuis Slimpay, avec un message qui ne dit pas
     * d'ou vient le trou.
     *
     * @param array<string, mixed> $champs
     */
    private function assertMandateFieldsAreComplete(?string $subscriberReference, array $champs): void
    {
        $manquants = [];

        if (null === $subscriberReference || '' === $subscriberReference) {
            $manquants[] = 'subscriber_reference';
        }

        foreach ([
            'givenName' => $champs['givenName'] ?? null,
            'familyName' => $champs['familyName'] ?? null,
            'billingAddress.street1' => $champs['billingAddress']['street1'] ?? null,
            'billingAddress.city' => $champs['billingAddress']['city'] ?? null,
            'billingAddress.postalCode' => $champs['billingAddress']['postalCode'] ?? null,
            'billingAddress.country' => $champs['billingAddress']['country'] ?? null,
        ] as $nom => $valeur) {
            if (null === $valeur || '' === $valeur) {
                $manquants[] = $nom;
            }
        }

        if ([] !== $manquants) {
            throw new \LogicException(sprintf(
                'Slimpay mandate fields are incomplete: %s.',
                implode(', ', $manquants),
            ));
        }
    }
}
