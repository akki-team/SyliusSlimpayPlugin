<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Tests\CommandHandler;

use Akki\SyliusSlimpayPlugin\Command\RefundPaymentRequest;
use Akki\SyliusSlimpayPlugin\CommandHandler\RefundPaymentRequestHandler;
use Akki\SyliusSlimpayPlugin\Tests\Fixture\Entities;
use Akki\SyliusSlimpayPlugin\Tests\Fixture\RecordingApi;
use Akki\SyliusSlimpayPlugin\Tests\Fixture\RecordingStateMachine;
use Akki\SyliusSlimpayPlugin\Util\ResourceSerializer;
use HapiClient\Hal\Resource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sylius\Bundle\PaymentBundle\Provider\PaymentRequestProviderInterface;
use Sylius\Component\Payment\Model\PaymentRequest;

final class RefundPaymentRequestHandlerTest extends TestCase
{
    #[Test]
    public function le_paiement_est_rembourse_en_totalite_par_virement_sur_son_mandat(): void
    {
        $payment = Entities::kmPayment();
        $payment->setDetails(['mandate_reference' => '1234_2026_12_15_10_30_00', 'label' => 'Order: 000042, Customer: 7']);
        $paymentRequest = Entities::paymentRequest($payment, PaymentRequest::ACTION_REFUND);
        $api = new RecordingApi(['create-payouts' => Resource::fromJson(['id' => 'payout-1', 'executionStatus' => 'toprocess'])]);
        $stateMachine = new RecordingStateMachine();

        $this->handle($paymentRequest, $api, $stateMachine);

        self::assertSame([
            'reference' => 'Refund KiosqueMag N°000042',
            'amount' => 12.5,
            'currency' => 'EUR',
            'scheme' => 'SEPA.CREDIT_TRANSFER',
            'label' => 'Order: 000042, Customer: 7',
            'executionDate' => null,
            'creditor' => ['reference' => 'mondadori'],
            'mandate' => ['reference' => '1234_2026_12_15_10_30_00'],
        ], $api->calls[0]['fields']);
        self::assertSame('payout-1', ResourceSerializer::unserializeResource($payment->getDetails()['payment'])->getState()['id']);
        self::assertSame([[$paymentRequest, 'sylius_payment_request', 'complete']], $stateMachine->applied);
    }

    #[Test]
    public function un_mandat_du_cadre_integre_1_14_n_a_sa_rum_que_dans_la_colonne(): void
    {
        $payment = Entities::kmPayment();
        $payment->setMandateReference('1234_2025_06_01_08_00_00');
        $api = new RecordingApi(['create-payouts' => new Resource()]);

        $this->handle(Entities::paymentRequest($payment, PaymentRequest::ACTION_REFUND), $api);

        self::assertSame(['reference' => '1234_2025_06_01_08_00_00'], $api->calls[0]['fields']['mandate']);
    }

    #[Test]
    public function sans_rum_le_remboursement_echoue_sans_appeler_slimpay(): void
    {
        $api = new RecordingApi();
        $stateMachine = new RecordingStateMachine();

        try {
            $this->handle(Entities::paymentRequest(Entities::kmPayment(), PaymentRequest::ACTION_REFUND), $api, $stateMachine);
            self::fail('Remboursement sans RUM accepté.');
        } catch (\LogicException) {
        }

        self::assertSame([], $api->calls);
        self::assertSame([], $stateMachine->applied);
    }

    #[Test]
    public function sans_reference_configuree_le_virement_porte_une_reference_neutre(): void
    {
        $payment = Entities::kmPayment();
        $config = Entities::CONFIG;
        unset($config['refund_reference']);
        $payment->setMethod(Entities::paymentMethod(config: $config));
        $payment->setDetails(['mandate_reference' => '1234_2026_12_15_10_30_00']);
        $api = new RecordingApi(['create-payouts' => Resource::fromJson(['id' => 'payout-2'])]);

        $this->handle(Entities::paymentRequest($payment, PaymentRequest::ACTION_REFUND), $api);

        self::assertSame('Refund N°000042', $api->calls[0]['fields']['reference']);
    }

    private function handle(PaymentRequest $paymentRequest, RecordingApi $api, ?RecordingStateMachine $stateMachine = null): void
    {
        $provider = $this->createStub(PaymentRequestProviderInterface::class);
        $provider->method('provide')->willReturn($paymentRequest);

        (new RefundPaymentRequestHandler($provider, $api, $stateMachine ?? new RecordingStateMachine()))(new RefundPaymentRequest('hash'));
    }
}
