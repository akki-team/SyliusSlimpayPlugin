<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Tests\Processor;

use Akki\SyliusSlimpayPlugin\Processor\OrderStateTransitionProcessor;
use Akki\SyliusSlimpayPlugin\Tests\Fixture\Entities;
use Akki\SyliusSlimpayPlugin\Tests\Fixture\RecordingApi;
use Akki\SyliusSlimpayPlugin\Tests\Fixture\RecordingStateMachine;
use Akki\SyliusSlimpayPlugin\Util\ResourceSerializer;
use HapiClient\Hal\Resource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Payment\Model\PaymentRequest;

final class OrderStateTransitionProcessorTest extends TestCase
{
    /** Tableau de `PaymentStatusAction` (1.14) : `markCaptured`, `markCanceled`, `markExpired`, le reste en attente. */
    public static function etats(): iterable
    {
        yield 'mandat signé' => ['closed.completed', 'complete'];
        yield 'abandon' => ['closed.aborted', 'cancel'];
        yield 'abandon par le client' => ['closed.aborted.aborted_byclient', 'cancel'];
        yield 'abandon par Slimpay (expiré)' => ['closed.aborted.aborted_byserver', 'fail'];
        yield 'en cours' => ['open.running', null];
        yield 'en attente de saisie' => ['open.not_running.suspended.awaiting_input', null];
    }

    #[Test]
    #[DataProvider('etats')]
    public function l_etat_relu_chez_slimpay_donne_la_transition_du_paiement(string $etat, ?string $transition): void
    {
        $payment = Entities::kmPayment();
        $payment->setDetails(['order' => ResourceSerializer::serializeResource(RecordingApi::order('ord-1', 'open.running'))]);
        $api = new RecordingApi([
            'search-order-by-id' => RecordingApi::order('ord-1', $etat),
            'get-mandate' => Resource::fromJson(['reference' => '1234_x', '_links' => ['https://api.slimpay.net/alps#get-bank-account' => ['href' => 'https://api.slimpay.test/b']]]),
            'get-bank-account' => Resource::fromJson(['iban' => 'FR7630006000011234567890189']),
        ]);
        $stateMachine = new RecordingStateMachine();

        (new OrderStateTransitionProcessor($api, $stateMachine))->process(new PaymentRequest($payment, $payment->getMethod()));

        self::assertSame(null === $transition ? [] : [[$payment, 'sylius_payment', $transition]], $stateMachine->applied);
        self::assertSame($etat, ResourceSerializer::unserializeResource($payment->getDetails()['order'])->getState()['state']);
        self::assertSame('closed.completed' === $etat, isset($payment->getDetails()['bank_account']));
    }

    #[Test]
    public function une_transition_refusee_par_la_state_machine_n_est_pas_appliquee(): void
    {
        $payment = Entities::kmPayment();
        $payment->setDetails(['order' => ResourceSerializer::serializeResource(RecordingApi::order('ord-1', 'open.running'))]);
        $stateMachine = new RecordingStateMachine(false);

        (new OrderStateTransitionProcessor(new RecordingApi(['search-order-by-id' => RecordingApi::order('ord-1', 'closed.aborted')]), $stateMachine))
            ->process(new PaymentRequest($payment, $payment->getMethod()));

        self::assertSame([], $stateMachine->applied);
    }
}
