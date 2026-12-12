<?php

declare(strict_types=1);

namespace Osmium\Services\Stripe\Models;

/**
 * Adapts Stripe to core's payment.* hooks (see ServiceHooks / ShopPaymentProviders).
 *
 * Every handler answers only for provider id 'stripe' and returns null for
 * anything else, so another payment service can coexist.
 */
class StripePaymentProvider
{
    public const ID = 'stripe';

    /**
     * payment.providers - advertise Stripe and whether it can take money now.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function provider(array $payload): array
    {
        $client = StripeConfig::client();

        return [
            'id' => self::ID,
            'label' => 'Stripe',
            'ready' => $client->isEnabled(),
            'frontend' => ['publishableKey' => $client->publishableKey()], // Public by design
            'methods' => StripeConfig::acceptedMethods(), // Shown as payment badges by the theme
            'settingsRoute' => 'settings/stripe/',
            'logo' => '/assets/services/stripe/logo.png', // Shown next to the order in admin
            'paymentUrl' => [ // The logo links here; {order_ref} is the PaymentIntent id
                'test' => 'https://dashboard.stripe.com/test/payments/{order_ref}',
                'live' => 'https://dashboard.stripe.com/payments/{order_ref}',
            ],
        ];
    }

    /**
     * payment.create - start a PaymentIntent for an order already written.
     *
     * @param array<string, mixed> $payload
     * @return array{ref: string, client_secret: string, test_mode: bool}|null
     * @throws \Osmium\Modules\Checkout\Services\ShopPaymentException
     */
    public static function create(array $payload): ?array
    {
        $notOurs = ($payload['provider'] ?? '') !== self::ID;
        if ($notOurs) return null;

        $client = StripeConfig::client();
        $finance = \Osmium\Core\Library\StoreFinance::forOsmium($payload['osmium']);
        $intent = $client->createPaymentIntent(order: $payload['order'], totals: $payload['totals'], finance: $finance);

        return [
            'ref' => $intent['id'],
            'client_secret' => $intent['client_secret'],
            'test_mode' => $client->isTestMode(),
        ];
    }

    /**
     * payment.confirm - ask Stripe what actually happened to the PaymentIntent.
     *
     * @param array<string, mixed> $payload
     * @return array{status: string, amount: float, currency: string, capture_ref: string, payer_email: ?string}|null
     * @throws \Osmium\Modules\Checkout\Services\ShopPaymentException
     */
    public static function confirm(array $payload): ?array
    {
        $notOurs = ($payload['provider'] ?? '') !== self::ID;
        if ($notOurs) return null;

        return StripeConfig::client()->confirmPayment((string) $payload['ref']);
    }
}
