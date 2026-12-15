<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Controller;

use Akki\SyliusSlimpayPlugin\Constants\Constants;
use Sylius\Bundle\PaymentBundle\Action\PaymentMethodNotifyAction;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * `/slimpay/notify` : même chemin et mêmes réponses que le `NotifyController` du greffon Payum.
 *
 * Ordre abandonné : 200 sans suite (il n'a pas de mandat, donc pas de paiement à retrouver). Ordre
 * terminé : passe la main à la notification standard Sylius, qui le vérifie auprès de l'API
 * (`SlimpayNotifyPaymentProvider`) puis relit l'état comme au retour du client. Autre état : 400.
 * L'état lu ici vient du corps, non signé : il ne sert qu'à trier, jamais à décider.
 */
#[AsController]
final readonly class NotifyAction
{
    public function __construct(
        #[Autowire(service: 'sylius.controller.payment_method_notify')]
        private PaymentMethodNotifyAction $paymentMethodNotifyAction,
    ) {
    }

    public function __invoke(Request $request, string $code): Response
    {
        $state = json_decode($request->getContent(), true)['state'] ?? null;

        if (false === is_string($state)) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        if (str_starts_with($state, Constants::ORDER_STATE_ABORT)) {
            return new Response();
        }

        if (false === str_starts_with($state, Constants::ORDER_STATE_COMPLETE)) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        ($this->paymentMethodNotifyAction)($request, $code);

        return new Response();
    }
}
