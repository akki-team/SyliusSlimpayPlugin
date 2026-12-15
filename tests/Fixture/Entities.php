<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Tests\Fixture;

use Akki\SyliusSlimpayPlugin\Model\CancelUrlAwareInterface;
use Akki\SyliusSlimpayPlugin\Model\MandateReferenceAwareInterface;
use Akki\SyliusSlimpayPlugin\Model\StreetComplementAwareInterface;
use Sylius\Component\Core\Model\Address;
use Sylius\Component\Core\Model\Customer;
use Sylius\Component\Core\Model\Order;
use Sylius\Component\Core\Model\Payment;
use Sylius\Component\Core\Model\PaymentMethod;
use Sylius\Component\Payment\Model\GatewayConfig;
use Sylius\Component\Payment\Model\PaymentRequest;

/** Entités Sylius réelles, en mémoire. Les variantes `Km*` portent les champs de KiosqueMag. */
final class Entities
{
    public const CONFIG = [
        'app_id' => 'app',
        'app_secret' => 'secret',
        'creditor_reference' => 'mondadori',
        'sandbox' => true,
        'default_checkout_mode' => 'redirect',
        'refund_reference' => 'Refund KiosqueMag N°%s',
    ];

    /** Paiement 1234 de 12,50 € de la commande 000042, client 7, adresse avec complément. */
    public static function kmPayment(?string $cancelUrl = null): KmPayment
    {
        $address = new KmAddress();
        $address->setFirstName('Zoé');
        $address->setLastName('L’Hôte');
        $address->setStreet('3 rue de l’Église');
        $address->streetComplement = 'Bâtiment B';
        $address->setCompany('Reworld');
        $address->setPostcode('75001');
        $address->setCity('Paris');
        $address->setCountryCode('FR');

        $customer = new Customer();
        self::setId($customer, 7);
        $customer->setEmail('zoe@example.com');

        $order = new KmOrder();
        $order->cancelUrl = $cancelUrl;
        self::setId($order, 42);
        $order->setNumber('000042');
        $order->setCurrencyCode('EUR');
        $order->setCustomer($customer);
        $order->setBillingAddress($address);

        $payment = new KmPayment();
        self::setId($payment, 1234);
        $payment->setCurrencyCode('EUR');
        $payment->setAmount(1250);
        $payment->setState(Payment::STATE_NEW);
        $payment->setMethod(self::paymentMethod());
        $order->addPayment($payment);

        return $payment;
    }

    public static function paymentMethod(string $code = 'slimpay', string $factoryName = 'slimpay', array $config = self::CONFIG): PaymentMethod
    {
        $gatewayConfig = new GatewayConfig();
        $gatewayConfig->setFactoryName($factoryName);
        $gatewayConfig->setGatewayName($code);
        $gatewayConfig->setConfig($config);

        $paymentMethod = new PaymentMethod();
        $paymentMethod->setCode($code);
        $paymentMethod->setGatewayConfig($gatewayConfig);

        return $paymentMethod;
    }

    public static function paymentRequest(Payment $payment, string $action, mixed $payload = null): PaymentRequest
    {
        $paymentRequest = new PaymentRequest($payment, $payment->getMethod());
        $paymentRequest->setAction($action);
        $paymentRequest->setPayload($payload);

        return $paymentRequest;
    }

    public static function setId(object $entity, int $id): void
    {
        (new \ReflectionProperty($entity, 'id'))->setValue($entity, $id);
    }
}

final class KmPayment extends Payment implements MandateReferenceAwareInterface
{
    private ?string $mandateReference = null;

    public function getMandateReference(): ?string
    {
        return $this->mandateReference;
    }

    // Même signature que `App\Entity\Payment\Payment` : le setter rend le paiement.
    public function setMandateReference(?string $mandateReference): self
    {
        $this->mandateReference = $mandateReference;

        return $this;
    }
}

final class KmOrder extends Order implements CancelUrlAwareInterface
{
    public ?string $cancelUrl = null;

    public function getCancelUrl(): ?string
    {
        return $this->cancelUrl;
    }
}

final class KmAddress extends Address implements StreetComplementAwareInterface
{
    public ?string $streetComplement = null;

    public function getStreetComplement(): ?string
    {
        return $this->streetComplement;
    }
}
