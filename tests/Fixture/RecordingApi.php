<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Tests\Fixture;

use Akki\SyliusSlimpayPlugin\Api\Api;
use Akki\SyliusSlimpayPlugin\Api\ClientFactoryInterface;
use HapiClient\Hal\Resource;
use Sylius\Component\Payment\Model\PaymentMethodInterface;

/**
 * Client Slimpay sans réseau : `doRequest()` note chaque appel et rend la ressource préparée pour
 * la relation suivie. Tout le reste est le vrai `Api`, construction des champs comprise.
 */
final class RecordingApi extends Api implements ClientFactoryInterface
{
    /** @var list<array{method: string, follow: string, fields: ?array, resource: ?Resource, urlVariables: ?array}> */
    public array $calls = [];

    /** @param array<string, Resource> $responses ressource rendue par relation (`create-orders`, `get-mandate`…) */
    public function __construct(private array $responses = [], array $options = Entities::CONFIG)
    {
        parent::__construct($options);
    }

    public function createFromPaymentMethod(PaymentMethodInterface $paymentMethod): Api
    {
        return $this;
    }

    /** @return list<string> */
    public function follows(): array
    {
        return array_column($this->calls, 'follow');
    }

    protected function doRequest(
        $method,
        $follow,
        ?array $fields = null,
        ?Resource $resource = null,
        ?array $urlVariables = null
    ) {
        $this->calls[] = compact('method', 'follow', 'fields', 'resource', 'urlVariables');

        return $this->responses[$follow] ?? throw new \LogicException(sprintf('Appel Slimpay inattendu : %s.', $follow));
    }

    /** Ordre Slimpay tel que l'API le rend, avec son lien d'approbation. */
    public static function order(string $id, string $state): Resource
    {
        return Resource::fromJson([
            'id' => $id,
            'state' => $state,
            'paymentScheme' => 'SEPA.DIRECT_DEBIT.CORE',
            '_links' => [
                'https://api.slimpay.net/alps#user-approval' => ['href' => 'https://checkout.slimpay.test/' . $id],
                'https://api.slimpay.net/alps#get-mandate' => ['href' => 'https://api.slimpay.test/mandates/m-' . $id],
            ],
        ]);
    }
}
