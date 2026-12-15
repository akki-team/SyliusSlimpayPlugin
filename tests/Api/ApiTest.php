<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Tests\Api;

use Akki\SyliusSlimpayPlugin\Tests\Fixture\RecordingApi;
use HapiClient\Hal\Resource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase
{
    private const SIGNATORY = ['givenName' => 'Zoé', 'familyName' => 'L’Hôte'];

    #[Test]
    public function la_rum_et_l_url_d_abandon_de_kiosquemag_partent_comme_en_1_14(): void
    {
        $api = new RecordingApi(['create-orders' => new Resource()]);

        $api->signMandate('7', 'SEPA.DIRECT_DEBIT.CORE', self::SIGNATORY, 'https://km.test/retour', 0, 'EUR', '1234_2026_12_15_10_30_00', 'https://km.test/echec');

        $fields = $api->calls[0]['fields'];
        self::assertSame(['POST', 'create-orders'], [$api->calls[0]['method'], $api->calls[0]['follow']]);
        self::assertSame(['reference' => '1234_2026_12_15_10_30_00', 'signatory' => self::SIGNATORY], $fields['items'][0]['mandate']);
        self::assertSame('https://km.test/echec', $fields['failureUrl']);
        self::assertSame('https://km.test/retour', $fields['successUrl']);
        self::assertSame('https://km.test/echec', $fields['cancelUrl']);
        self::assertArrayNotHasKey('returnUrl', $fields);
        self::assertSame(['reference' => 'mondadori'], $fields['creditor']);
        self::assertSame(['reference' => '7'], $fields['subscriber']);
    }

    #[Test]
    public function sans_rum_ni_url_d_abandon_la_requete_reste_celle_de_la_branche_uh(): void
    {
        $api = new RecordingApi(['create-orders' => new Resource()]);

        $api->signMandate('7', 'SEPA.DIRECT_DEBIT.CORE', self::SIGNATORY, 'https://uh.test/retour');

        $fields = $api->calls[0]['fields'];
        self::assertSame(['signatory' => self::SIGNATORY], $fields['items'][0]['mandate']);
        self::assertSame('https://uh.test/retour', $fields['returnUrl']);
        self::assertArrayNotHasKey('successUrl', $fields);
        self::assertCount(1, $fields['items']);
    }

    #[Test]
    public function une_url_d_abandon_vide_vaut_absence_comme_en_1_14(): void
    {
        $api = new RecordingApi(['create-orders' => new Resource()]);

        $api->signMandate('7', 'SEPA.DIRECT_DEBIT.CORE', self::SIGNATORY, 'https://km.test/retour', 0, 'EUR', 'R', '');

        self::assertSame('https://km.test/retour', $api->calls[0]['fields']['returnUrl']);
        self::assertArrayNotHasKey('cancelUrl', $api->calls[0]['fields']);
    }

    #[Test]
    public function le_remboursement_est_un_virement_sur_le_mandat_du_creancier(): void
    {
        $api = new RecordingApi(['create-payouts' => new Resource()]);

        $api->refundPayment('SEPA.CREDIT_TRANSFER', 'RUM-1', ['amount' => 12.5]);

        self::assertSame(['POST', 'create-payouts'], [$api->calls[0]['method'], $api->calls[0]['follow']]);
        self::assertSame([
            'amount' => 12.5,
            'creditor' => ['reference' => 'mondadori'],
            'mandate' => ['reference' => 'RUM-1'],
            'scheme' => 'SEPA.CREDIT_TRANSFER',
        ], $api->calls[0]['fields']);
    }

    #[Test]
    public function l_ordre_est_relu_par_son_identifiant_depuis_la_racine_de_l_api(): void
    {
        $api = new RecordingApi(['search-order-by-id' => new Resource()]);

        $api->getOrder('ord-1');

        self::assertSame(['GET', 'search-order-by-id'], [$api->calls[0]['method'], $api->calls[0]['follow']]);
        self::assertSame(['id' => 'ord-1'], $api->calls[0]['urlVariables']);
        self::assertNull($api->calls[0]['resource']);
    }
}
