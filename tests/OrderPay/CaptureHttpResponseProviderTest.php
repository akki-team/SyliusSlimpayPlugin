<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Tests\OrderPay;

use Akki\SyliusSlimpayPlugin\OrderPay\Provider\CaptureHttpResponseProvider;
use Akki\SyliusSlimpayPlugin\Tests\Fixture\Entities;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Payment\Model\PaymentRequest;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class CaptureHttpResponseProviderTest extends TestCase
{
    #[Test]
    public function la_redirection_part_vers_slimpay(): void
    {
        $response = $this->provider()->getResponse(new Request(), $this->paymentRequest(['url' => 'https://checkout.slimpay.test/ord-1']));

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('https://checkout.slimpay.test/ord-1', $response->getTargetUrl());
        self::assertSame(303, $response->getStatusCode());
    }

    #[Test]
    public function le_cadre_integre_est_rendu_tel_quel_dans_la_page(): void
    {
        $response = $this->provider()->getResponse(new Request(), $this->paymentRequest(['iframe' => '<div id="slimpay"><script>s()</script></div>']));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<div id="slimpay"><script>s()</script></div>', (string) $response->getContent());
    }

    private function provider(): CaptureHttpResponseProvider
    {
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__ . '/../../src/Resources/views', 'AkkiSyliusSlimpayPlugin');

        return new CaptureHttpResponseProvider(new Environment($loader));
    }

    private function paymentRequest(array $responseData): PaymentRequest
    {
        $paymentRequest = Entities::paymentRequest(Entities::kmPayment(), PaymentRequest::ACTION_CAPTURE);
        $paymentRequest->setResponseData($responseData);

        return $paymentRequest;
    }
}
