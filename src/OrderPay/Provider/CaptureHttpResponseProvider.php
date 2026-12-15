<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\OrderPay\Provider;

use Sylius\Bundle\PaymentBundle\Provider\HttpResponseProviderInterface;
use Sylius\Component\Payment\Model\PaymentRequestInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * Rend la sortie de la capture : redirection vers Slimpay, ou page portant le cadre integre.
 *
 * Sous Payum, `CheckoutRedirectAction' levait `HttpRedirect' et `CheckoutIframeAction' rendait
 * `capture.html.twig' (`{{ snippet|raw }}') par `SlimpayHttpResponse'. Le gabarit du cadre se
 * surcharge cote projet (`templates/bundles/AkkiSyliusSlimpayPlugin/shop/checkout_iframe.html.twig').
 */
final readonly class CaptureHttpResponseProvider implements HttpResponseProviderInterface
{
    public function __construct(private Environment $twig)
    {
    }

    public function supports(
        Request $request,
        PaymentRequestInterface $paymentRequest,
    ): bool {
        return PaymentRequestInterface::STATE_PROCESSING === $paymentRequest->getState();
    }

    public function getResponse(
        Request $request,
        PaymentRequestInterface $paymentRequest,
    ): Response {
        $data = $paymentRequest->getResponseData();

        if (isset($data['url'])) {
            return new RedirectResponse($data['url'], Response::HTTP_SEE_OTHER);
        }

        if (isset($data['iframe'])) {
            return new Response($this->twig->render('@AkkiSyliusSlimpayPlugin/shop/checkout_iframe.html.twig', [
                'snippet' => $data['iframe'],
                'payment_request' => $paymentRequest,
            ]));
        }

        throw new \LogicException('Neither the Slimpay checkout "url" nor its "iframe" has been provided.');
    }
}
