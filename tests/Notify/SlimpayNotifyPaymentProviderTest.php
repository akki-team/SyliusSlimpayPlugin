<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Tests\Notify;

use Akki\SyliusSlimpayPlugin\Notify\SlimpayNotifyPaymentProvider;
use Akki\SyliusSlimpayPlugin\Tests\Fixture\Entities;
use Akki\SyliusSlimpayPlugin\Tests\Fixture\RecordingApi;
use Akki\SyliusSlimpayPlugin\Util\ResourceSerializer;
use HapiClient\Hal\Resource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Core\Repository\PaymentRepositoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class SlimpayNotifyPaymentProviderTest extends TestCase
{
    #[Test]
    public function un_ordre_termine_relu_chez_slimpay_rend_le_paiement_de_sa_rum(): void
    {
        $payment = $this->payment('ord-1');
        $apiOrder = RecordingApi::order('ord-1', 'closed.completed');
        $api = $this->api($apiOrder);
        $repository = $this->createMock(PaymentRepositoryInterface::class);
        $repository->expects(self::once())->method('find')->with(1234)->willReturn($payment);

        $found = (new SlimpayNotifyPaymentProvider($api, $repository))->getPayment($this->notification('ord-1'), Entities::paymentMethod());

        self::assertSame($payment, $found);
        self::assertSame(['search-order-by-id', 'get-mandate'], $api->follows());
        // Le mandat est suivi depuis l'ordre rendu par l'API, jamais depuis le corps reçu.
        self::assertSame($apiOrder, $api->calls[1]['resource']);
    }

    #[Test]
    public function seul_l_identifiant_du_corps_est_lu_l_etat_vient_de_l_api(): void
    {
        $api = $this->api(RecordingApi::order('ord-1', 'open.running'));

        $this->expectException(BadRequestHttpException::class);

        (new SlimpayNotifyPaymentProvider($api, $this->repository($this->payment('ord-1'))))
            ->getPayment($this->notification('ord-1', 'closed.completed'), Entities::paymentMethod());
    }

    #[Test]
    public function un_identifiant_qui_n_en_est_pas_un_est_refuse_sans_appeler_slimpay(): void
    {
        $api = $this->api(RecordingApi::order('ord-1', 'closed.completed'));

        try {
            (new SlimpayNotifyPaymentProvider($api, $this->repository(null)))
                ->getPayment($this->notification('../../oauth/token'), Entities::paymentMethod());
            self::fail('Identifiant accepté.');
        } catch (BadRequestHttpException) {
        }

        try {
            (new SlimpayNotifyPaymentProvider($api, $this->repository(null)))
                ->getPayment(new Request([], [], [], [], [], [], 'pas du json'), Entities::paymentMethod());
            self::fail('Corps invalide accepté.');
        } catch (BadRequestHttpException) {
        }

        self::assertSame([], $api->calls);
    }

    #[Test]
    public function une_rum_qui_ne_commence_pas_par_un_identifiant_de_paiement_est_introuvable(): void
    {
        $api = $this->api(RecordingApi::order('ord-1', 'closed.completed'), 'SLMP-123456');
        $repository = $this->createMock(PaymentRepositoryInterface::class);
        $repository->expects(self::never())->method('find');

        $this->expectException(NotFoundHttpException::class);

        (new SlimpayNotifyPaymentProvider($api, $repository))->getPayment($this->notification('ord-1'), Entities::paymentMethod());
    }

    #[Test]
    public function un_paiement_qui_ne_porte_pas_cet_ordre_est_refuse(): void
    {
        $this->expectException(NotFoundHttpException::class);

        (new SlimpayNotifyPaymentProvider($this->api(RecordingApi::order('ord-1', 'closed.completed')), $this->repository($this->payment('ord-ancien'))))
            ->getPayment($this->notification('ord-1'), Entities::paymentMethod());
    }

    #[Test]
    public function un_paiement_d_une_autre_methode_est_refuse(): void
    {
        $this->expectException(NotFoundHttpException::class);

        (new SlimpayNotifyPaymentProvider($this->api(RecordingApi::order('ord-1', 'closed.completed')), $this->repository($this->payment('ord-1'))))
            ->getPayment($this->notification('ord-1'), Entities::paymentMethod('slimpay_dsn'));
    }

    #[Test]
    public function seule_la_fabrique_slimpay_est_prise_en_charge(): void
    {
        $provider = new SlimpayNotifyPaymentProvider(new RecordingApi(), $this->repository(null));

        self::assertTrue($provider->supports(new Request(), Entities::paymentMethod()));
        self::assertFalse($provider->supports(new Request(), Entities::paymentMethod('lyra_reworld', 'payzen')));
    }

    private function payment(string $slimpayOrderId): PaymentInterface
    {
        $payment = Entities::kmPayment();
        $payment->setDetails(['order' => ResourceSerializer::serializeResource(RecordingApi::order($slimpayOrderId, 'open.running'))]);

        return $payment;
    }

    private function api(Resource $order, string $mandateReference = '1234_2026_12_15_10_30_00'): RecordingApi
    {
        return new RecordingApi([
            'search-order-by-id' => $order,
            'get-mandate' => Resource::fromJson(['reference' => $mandateReference]),
        ]);
    }

    private function repository(?PaymentInterface $payment): PaymentRepositoryInterface
    {
        $repository = $this->createStub(PaymentRepositoryInterface::class);
        $repository->method('find')->willReturn($payment);

        return $repository;
    }

    /** Corps d'une notification Slimpay : l'ordre en HAL, avec des liens choisis par l'expéditeur. */
    private function notification(string $orderId, string $state = 'closed.completed'): Request
    {
        return new Request([], [], [], [], [], [], json_encode([
            'id' => $orderId,
            'state' => $state,
            '_links' => ['https://api.slimpay.net/alps#get-mandate' => ['href' => 'https://attaquant.test/vol-de-jeton']],
        ], JSON_THROW_ON_ERROR));
    }
}
