<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Tests\CommandHandler;

use Akki\SyliusSlimpayPlugin\Command\CapturePaymentRequest;
use Akki\SyliusSlimpayPlugin\CommandHandler\CapturePaymentRequestHandler;
use Akki\SyliusSlimpayPlugin\Provider\MandateFieldsProvider;
use Akki\SyliusSlimpayPlugin\Provider\PaymentDetailsProvider;
use Akki\SyliusSlimpayPlugin\Tests\Fixture\Entities;
use Akki\SyliusSlimpayPlugin\Tests\Fixture\RecordingApi;
use Akki\SyliusSlimpayPlugin\Tests\Fixture\RecordingStateMachine;
use HapiClient\Hal\Resource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sylius\Bundle\CoreBundle\OrderPay\Provider\UrlProviderInterface;
use Sylius\Bundle\PaymentBundle\Provider\PaymentRequestProviderInterface;
use Sylius\Component\Core\Model\Payment;
use Sylius\Component\Payment\Model\PaymentRequest;
use Symfony\Component\Clock\MockClock;

final class CapturePaymentRequestHandlerTest extends TestCase
{
    private const PAY_URL = 'https://km.test/pay/hash';

    #[Test]
    public function la_rum_de_kiosquemag_est_fabriquee_posee_et_envoyee(): void
    {
        $payment = Entities::kmPayment();
        $api = $this->api('redirect');
        $paymentRequest = Entities::paymentRequest($payment, PaymentRequest::ACTION_CAPTURE);
        $stateMachine = new RecordingStateMachine();

        $this->handle($paymentRequest, $api, $stateMachine);

        self::assertSame('1234_2026_12_15_10_30_00', $payment->getMandateReference());
        self::assertSame('1234_2026_12_15_10_30_00', $payment->getDetails()['mandate_reference']);
        $fields = $api->calls[0]['fields'];
        self::assertSame('1234_2026_12_15_10_30_00', $fields['items'][0]['mandate']['reference']);
        self::assertSame(self::PAY_URL, $fields['returnUrl']);
        self::assertSame('Bâtiment B', $fields['items'][0]['mandate']['signatory']['billingAddress']['street2']);
        self::assertSame(['url' => 'https://checkout.slimpay.test/ord-1'], $paymentRequest->getResponseData());
        self::assertSame([[$paymentRequest, 'sylius_payment_request', 'process']], $stateMachine->applied);
    }

    #[Test]
    public function une_rum_deja_posee_est_reprise_comme_en_1_14(): void
    {
        $payment = Entities::kmPayment();
        $payment->setDetails(['mandate_reference' => '1234_2026_01_01_00_00_00']);
        $api = $this->api('redirect');

        $this->handle(Entities::paymentRequest($payment, PaymentRequest::ACTION_CAPTURE), $api);

        self::assertSame('1234_2026_01_01_00_00_00', $api->calls[0]['fields']['items'][0]['mandate']['reference']);
        self::assertSame('1234_2026_01_01_00_00_00', $payment->getMandateReference());
    }

    #[Test]
    public function l_url_d_abandon_de_la_commande_part_au_changement_d_iban(): void
    {
        $payment = Entities::kmPayment('https://km.test/compte/moyens-de-paiement/echec-sepa');
        $api = $this->api('redirect');

        $this->handle(Entities::paymentRequest($payment, PaymentRequest::ACTION_CAPTURE), $api);

        $fields = $api->calls[0]['fields'];
        self::assertSame('https://km.test/compte/moyens-de-paiement/echec-sepa', $fields['cancelUrl']);
        self::assertSame('https://km.test/compte/moyens-de-paiement/echec-sepa', $fields['failureUrl']);
        self::assertSame(self::PAY_URL, $fields['successUrl']);
        self::assertSame('https://km.test/compte/moyens-de-paiement/echec-sepa', $payment->getDetails()['cancel_url']);
    }

    #[Test]
    public function le_cadre_integre_rend_le_html_et_revient_sur_l_url_de_la_charge_utile(): void
    {
        $payment = Entities::kmPayment();
        $api = $this->api('iframeembedded');
        $paymentRequest = Entities::paymentRequest($payment, PaymentRequest::ACTION_CAPTURE, ['return_url' => 'https://km.test/slimpay-return-iframe?tokenValue=t']);

        $this->handle($paymentRequest, $api);

        self::assertSame('https://km.test/slimpay-return-iframe?tokenValue=t', $api->calls[0]['fields']['returnUrl']);
        self::assertSame(['GET', 'extended-user-approval', ['mode' => 'iframeembedded']], [$api->calls[1]['method'], $api->calls[1]['follow'], $api->calls[1]['urlVariables']]);
        self::assertSame(['iframe' => '<div id="slimpay">mandat</div>'], $paymentRequest->getResponseData());
        self::assertSame('iframeembedded', $payment->getDetails()['checkout_mode']);
    }

    #[Test]
    public function un_mode_inconnu_est_refuse_avant_d_ouvrir_un_ordre_chez_slimpay(): void
    {
        $api = $this->api('popup');

        try {
            $this->handle(Entities::paymentRequest(Entities::kmPayment(), PaymentRequest::ACTION_CAPTURE), $api);
            self::fail('Mode inconnu accepté.');
        } catch (\LogicException $exception) {
            self::assertStringContainsString('"popup"', $exception->getMessage());
        }

        self::assertSame([], $api->calls);
    }

    #[Test]
    public function un_paiement_sans_rum_laisse_slimpay_la_fabriquer_comme_sur_la_branche_uh(): void
    {
        $kmPayment = Entities::kmPayment();
        $payment = new Payment();
        $payment->setCurrencyCode('EUR');
        $payment->setMethod($kmPayment->getMethod());
        $kmPayment->getOrder()->addPayment($payment);
        $api = $this->api('redirect');

        $this->handle(Entities::paymentRequest($payment, PaymentRequest::ACTION_CAPTURE), $api);

        self::assertArrayNotHasKey('reference', $api->calls[0]['fields']['items'][0]['mandate']);
        self::assertArrayNotHasKey('mandate_reference', $payment->getDetails());
    }

    private function api(string $checkoutMode): RecordingApi
    {
        return new RecordingApi([
            'create-orders' => RecordingApi::order('ord-1', 'open.not_running.not_started'),
            'extended-user-approval' => Resource::fromJson(['content' => base64_encode('<div id="slimpay">mandat</div>')]),
        ], ['default_checkout_mode' => $checkoutMode] + Entities::CONFIG);
    }

    private function handle(PaymentRequest $paymentRequest, RecordingApi $api, ?RecordingStateMachine $stateMachine = null): void
    {
        $paymentRequestProvider = $this->createStub(PaymentRequestProviderInterface::class);
        $paymentRequestProvider->method('provide')->willReturn($paymentRequest);
        $payUrlProvider = $this->createStub(UrlProviderInterface::class);
        $payUrlProvider->method('getUrl')->willReturn(self::PAY_URL);

        (new CapturePaymentRequestHandler(
            $paymentRequestProvider,
            $api,
            new MandateFieldsProvider(),
            new PaymentDetailsProvider(),
            $payUrlProvider,
            $stateMachine ?? new RecordingStateMachine(),
            new MockClock('2026-12-15 10:30:00'),
        ))(new CapturePaymentRequest('hash'));
    }
}
