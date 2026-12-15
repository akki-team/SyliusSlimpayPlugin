<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Tests\Controller;

use Akki\SyliusSlimpayPlugin\Controller\NotifyAction;
use Akki\SyliusSlimpayPlugin\Tests\Fixture\Entities;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sylius\Bundle\PaymentBundle\Action\PaymentMethodNotifyAction;
use Sylius\Bundle\PaymentBundle\Announcer\PaymentRequestAnnouncerInterface;
use Sylius\Bundle\PaymentBundle\Processor\NotifyPayloadProcessorInterface;
use Sylius\Bundle\PaymentBundle\Provider\NotifyPaymentProviderInterface;
use Sylius\Bundle\PaymentBundle\Provider\NotifyResponseProviderInterface;
use Sylius\Component\Payment\Factory\PaymentRequestFactoryInterface;
use Sylius\Component\Payment\Model\PaymentRequest;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Sylius\Component\Payment\Repository\PaymentMethodRepositoryInterface;
use Sylius\Component\Payment\Repository\PaymentRequestRepositoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class NotifyActionTest extends TestCase
{
    /** @var list<PaymentRequestInterface> */
    private array $dispatched = [];

    #[Test]
    public function un_ordre_termine_part_en_notification_sylius_sur_la_methode_de_la_route(): void
    {
        $response = $this->action()($this->notification('closed.completed'), 'slimpay');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertCount(1, $this->dispatched);
        self::assertSame(PaymentRequestInterface::ACTION_NOTIFY, $this->dispatched[0]->getAction());
    }

    #[Test]
    public function un_ordre_abandonne_est_acquitte_sans_suite_comme_en_1_14(): void
    {
        $response = $this->action()($this->notification('closed.aborted.aborted_byclient'), 'slimpay');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame([], $this->dispatched);
    }

    #[Test]
    public function un_autre_etat_ou_un_corps_illisible_rend_400_comme_en_1_14(): void
    {
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->action()($this->notification('open.running'), 'slimpay')->getStatusCode());
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->action()(new Request([], [], [], [], [], [], 'x'), 'slimpay')->getStatusCode());
        self::assertSame([], $this->dispatched);
    }

    private function action(): NotifyAction
    {
        $payment = Entities::kmPayment();

        $paymentMethodRepository = $this->createStub(PaymentMethodRepositoryInterface::class);
        $paymentMethodRepository->method('findOneBy')->willReturn($payment->getMethod());
        $notifyPaymentProvider = $this->createStub(NotifyPaymentProviderInterface::class);
        $notifyPaymentProvider->method('getPayment')->willReturn($payment);
        $paymentRequestFactory = $this->createStub(PaymentRequestFactoryInterface::class);
        $paymentRequestFactory->method('create')->willReturnCallback(static fn ($payment, $method) => new PaymentRequest($payment, $method));
        $announcer = $this->createStub(PaymentRequestAnnouncerInterface::class);
        $announcer->method('dispatchPaymentRequestCommand')->willReturnCallback(function (PaymentRequestInterface $paymentRequest): void {
            $this->dispatched[] = $paymentRequest;
        });
        $notifyResponseProvider = $this->createStub(NotifyResponseProviderInterface::class);
        $notifyResponseProvider->method('provide')->willReturn(new Response('', Response::HTTP_NO_CONTENT));

        return new NotifyAction(new PaymentMethodNotifyAction(
            $paymentMethodRepository,
            $notifyPaymentProvider,
            $paymentRequestFactory,
            $this->createStub(NotifyPayloadProcessorInterface::class),
            $this->createStub(PaymentRequestRepositoryInterface::class),
            $announcer,
            $notifyResponseProvider,
        ));
    }

    private function notification(string $state): Request
    {
        return new Request([], [], [], [], [], [], json_encode(['id' => 'ord-1', 'state' => $state], JSON_THROW_ON_ERROR));
    }
}
