# Slimpay pour Sylius

Passerelle de paiement Slimpay pour Sylius 2, bâtie sur **PaymentRequest**.

Elle remplace `akki-team/sylius-payum-slimpay2-plugin`, qui reposait sur Payum. Les deux paquets
peuvent cohabiter : la bascule se fait passerelle par passerelle, par `use_payum`.

Le greffon sert deux projets : la branche `uh` (UH) et KiosqueMag, dont la lignée `master` du
greffon Payum avait divergé (RUM, URL d'abandon, remboursement). Les comportements propres à
KiosqueMag sont activés par des interfaces que ses entités implémentent ; sans elles, le
comportement reste celui de la branche `uh`.

## Installation

```bash
composer require akki-team/sylius-slimpay-plugin
```

`config/bundles.php` :

```php
Akki\SyliusSlimpayPlugin\AkkiSyliusSlimpayPlugin::class => ['all' => true],
```

Routes (`config/routes/akki_sylius_slimpay.yaml`), seulement pour recevoir les notifications :

```yaml
akki_sylius_slimpay:
    resource: '@AkkiSyliusSlimpayPlugin/Resources/config/routes.php'
```

## Configuration de la passerelle

Les clés sont identiques à celles du greffon Payum, afin que les passerelles déjà enregistrées
restent lisibles : `app_id`, `app_secret`, `creditor_reference`, `sandbox`, `default_checkout_mode`
(`redirect`, `iframeembedded` ou `iframepopin`).

## Ce qui est pris en charge

| Action | État |
|---|---|
| Capture : signature de mandat SEPA, alias de carte | oui, `redirect` et cadre intégré (`iframeembedded`, `iframepopin`) |
| Statut au retour du client | oui |
| Notification serveur | oui, `POST /slimpay/notify` |
| Remboursement | oui, total, par virement SEPA |
| Changement d'IBAN (espace client KiosqueMag) | oui : nouveau mandat par la capture, avec l'URL d'abandon de la commande |
| `amendBankAccount` / `update-bank-account` | non câblé : l'`Api` les expose toujours, aucun projet ne s'en sert |
| Annulation | non : elle levait `LogicException('Not implemented')` sous Payum |

### Opt-in KiosqueMag

| Interface (`Akki\SyliusSlimpayPlugin\Model`) | Implémentée par | Effet |
|---|---|---|
| `MandateReferenceAwareInterface` | `App\Entity\Payment\Payment` (`mandate_reference`) | RUM `{id du paiement}_{AAAA_MM_JJ_HH_MM_SS}` fabriquée une fois par paiement, posée sur le paiement et dans `details.mandate_reference`, envoyée à Slimpay. Sans elle, Slimpay fabrique la RUM |
| `CancelUrlAwareInterface` | `App\Entity\Order\Order` (`cancel_url`) | URL renseignée : `failureUrl` et `cancelUrl`, retour en `successUrl` (sinon `returnUrl`) ; copiée dans `details.cancel_url` |
| `StreetComplementAwareInterface` | `App\Entity\Addressing\Address` | `street2` du signataire et `details.address2` = complément de rue (sinon la société) |

Les trois méthodes existent déjà dans les entités KiosqueMag : il suffit d'ajouter `implements`.

### Capture

`/order/{token}/pay` → demande `capture`. Le retour se fait sur `/pay/{hash}`, où `CaptureEnd`
relit l'ordre : encore ouvert, la demande reste en attente ; clos, elle devient finale.

- `redirect` : redirection 303 vers Slimpay.
- Cadre intégré : `responseData.iframe` porte le HTML de Slimpay (`extended-user-approval`), rendu
  par `@AkkiSyliusSlimpayPlugin/shop/checkout_iframe.html.twig` (page nue, à surcharger dans
  `templates/bundles/AkkiSyliusSlimpayPlugin/shop/` pour la mettre dans la mise en page du site).
- Charge utile `{"return_url": "…"}` : remplace `/pay/{hash}` comme URL de retour. C'est ce dont a
  besoin le composant `SlimpayIframe` de KiosqueMag, qui revient sur sa propre route.

### Notification

`POST /slimpay/notify/{code}` (`code` = `slimpay` par défaut, le code en dur du contrôleur 1.14 ;
même chemin que le greffon Payum, dont la route n'avait jamais été importée dans KiosqueMag).

Slimpay ne signe pas ses notifications. Le corps sert seulement à trier, comme en 1.14 : ordre
abandonné → 200 sans suite, autre chose qu'un ordre terminé → 400. Un ordre terminé passe par la
notification standard Sylius : `SlimpayNotifyPaymentProvider` ne garde du corps que l'identifiant,
relit l'ordre auprès de l'API avec les identifiants de la passerelle, suit le mandat depuis l'ordre
relu, retrouve le paiement par la RUM (préfixe `{id}_`), et vérifie qu'il appartient à la méthode et
porte cet ordre dans ses `details`. La demande `notify` fait ensuite la même relecture que le statut
(transition du paiement, `reference` et `bank_account` dans les `details`). Un paiement sans RUM
fabriquée par le site (branche `uh`) n'est pas retrouvable : 404.

### Remboursement

Demande `refund` : virement `create-payouts` sur le mandat (`details.mandate_reference`, à défaut la
RUM du paiement), montant total du paiement, référence `refund_reference` de la
passerelle (`Refund N°%s` par défaut, `%s` = numéro de commande), libellé et
date d'exécution lus dans les `details` ; le virement est rangé dans `details.payment`, comme en
1.14. **Écart voulu** : le montant part en euros (`amount / 100`) ; 1.14 envoyait des centimes.

Le gestionnaire n'applique aucune transition de paiement : en 1.14, le remboursement était lancé par
la transition `refund` elle-même (rappel winzou `refund_order`). C'est au projet de créer la demande
au même endroit (voir ci-dessous).

## Tests

Sans réseau (`Api` dont `doRequest()` est simulé) :

```bash
vendor/bin/phpunit --bootstrap tests/bootstrap.php tests
```

Sans vendor local, l'amorce charge `/app/vendor/autoload.php` (conteneur du projet Sylius 2) et
place `src/` devant la copie du greffon que ce vendor contient déjà.

## Reste à faire pour l'intégration à KiosqueMag

- Entités : `implements` des trois interfaces ci-dessus.
- `use_payum = 0` sur la passerelle `slimpay` (migration) et chiffrement des configurations.
- Importer `routes.php` ; déclarer `https://<site>/slimpay/notify` chez Slimpay seulement si l'on
  veut les notifications (aujourd'hui elles tombent en 404).
- **Remboursement** : remplacer `KiosquemagRefundProcessor` / `SlimpayRefundRequestFactory` par un
  écouteur de la transition `refund` du graphe `sylius_payment` qui crée une `PaymentRequest`
  `refund` (`sylius.factory.payment_request`, `setAction('refund')`, dépôt, puis
  `PaymentRequestAnnouncerInterface::dispatchPaymentRequestCommand()`).
- **Cadre intégré** (`SlimpayIframe`, `SlimpayService`) : remplacer les appels directs à l'API et
  le jeton Payum par une demande `capture` créée sur le paiement du panier, avec la charge utile
  `return_url` = `km_ajax_slimpay_return_iframe` ; afficher `responseData.iframe` ; au retour,
  relancer la demande (`CaptureEnd` relit l'ordre et fait avancer le paiement) au lieu d'écrire les
  états à la main, puis rediriger vers `/order/after-pay/{hash}`. `resetPayment()` n'a plus de jeton
  Payum à supprimer.
- Changement d'IBAN (`updateSepaAction`) : rien à changer, il passe par `/order/{token}/pay` et
  `Order::cancelUrl`. À vérifier en recette avec `default_checkout_mode = iframeembedded` : en 1.14
  ce chemin levait vraisemblablement une exception (`authorize_template` absent du modèle Payum,
  lu dans le code, non vérifié en recette) ; il rend
  désormais le cadre dans la page du greffon.
- Commande de rattrapage `km:update-verified-orders` (`UpdateOrdersVerifiedCommand`) : passer de
  `Akki\SyliusPayumSlimpayPlugin\Api\Api` à `Akki\SyliusSlimpayPlugin\Api\Api` (constructeur sans
  client HTTP Payum).
- `akki-team/hapiclient` lève des dépréciations PHP 8.4/8.5 (paramètres implicitement nullables,
  transtypage `(boolean)`) : à corriger dans ce fork-là.
- Recette sur le bac à sable Slimpay : mandat en redirection et en cadre, abandon, changement
  d'IBAN, notification, remboursement.

## Licence

MIT.
