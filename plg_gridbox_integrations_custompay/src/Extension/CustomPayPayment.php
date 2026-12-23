<?php
namespace Joomla\Plugin\GridboxIntegrations\CustomPay\Extension;

defined('_JEXEC') or die;

use Balbooa\Component\Gridbox\Site\Exceptions\PaymentException;
use Balbooa\Component\Gridbox\Site\Payments\Contracts\BasePayment;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

class CustomPayPayment extends BasePayment
{
    private const API = 'https://api.custompay.example';
    private const SANDBOX_API = 'https://sandbox.custompay.example';
    private const LOG = 'payment-custompay';

    protected string $type = 'custompay';

    protected array $requiredSettings = [
        'secret_key' => 'Secret Key',
    ];

    public function onSubmit(): void
    {
        if (!$this->order) {
            throw new PaymentException('The payment could not be started. Please try again.', 404);
        }

        $app = Factory::getApplication();
        if ((int) $this->order->published === 1) {
            $app->redirect($this->getRedirectUrl());
        }

        $payload = json_encode([
            'amount' => $this->getOrderAmount(),
            'currency' => strtoupper($this->currency->code),
            'description' => $this->getDescription(),
            'callback_url' => $this->getWebhookUrl(),
            'return_url' => $this->getRedirectUrl(),
            'reference' => (string) $this->order->id,
        ]);

        try {
            $response = $this->request($this->getApiUrl() . '/payments', $payload, [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->getSettingValue('secret_key'),
            ]);
        } catch (\Throwable) {
            $response = null;
        }

        $paymentId = is_scalar($response->id ?? null) ? trim((string) $response->id) : '';
        $url = is_string($response->checkout_url ?? null) ? $response->checkout_url : '';
        if ($paymentId === '' || !$this->isSecureUrl($url)) {
            $this->log('payment not created');

            throw new PaymentException('The payment could not be started. Please try again.', 502);
        }

        $this->updateOrderParams($paymentId);
        $app->redirect($url);
    }

    public function onWebHook(): void
    {
        $raw = (string) file_get_contents('php://input');
        $signature = $this->input->server->getString('HTTP_X_CUSTOMPAY_SIGNATURE', '');
        $expected = hash_hmac('sha256', $raw, (string) $this->getSettingValue('secret_key'));
        if ($signature === '' || !hash_equals($expected, $signature)) {
            $this->log('webhook rejected: invalid signature');
            http_response_code(400);

            return;
        }

        $event = json_decode($raw);
        $paymentId = is_object($event) && is_scalar($event->payment_id ?? null) ? trim((string) $event->payment_id) : '';
        if ($paymentId === '') {
            http_response_code(400);

            return;
        }

        $this->order = null;
        $this->getOrderByParams($paymentId);
        if (!$this->order) {
            echo 'OK';

            return;
        }

        $status = is_string($event->status ?? null) ? $event->status : '';
        $this->log("payment $paymentId: $status");
        if ($status === 'paid') {
            $this->approve($paymentId, $event);
        } elseif (in_array($status, ['failed', 'cancelled'], true)) {
            $this->cancelOrder();
        }

        echo 'OK';
    }

    public function onAfterRedirect(): void
    {
    }

    private function approve(string $paymentId, object $event): void
    {
        $amount = $event->amount ?? null;
        $currency = is_string($event->currency ?? null) ? strtoupper($event->currency) : '';
        if (!is_numeric($amount)
            || (int) round((float) $amount * 100) !== (int) round((float) $this->getOrderAmount() * 100)
            || $currency !== strtoupper($this->currency->code)
        ) {
            $this->log("payment $paymentId: paid $amount $currency, expected {$this->getOrderAmount()} {$this->currency->code}");

            return;
        }

        $this->approveOrder($paymentId);
    }

    protected function getOrderIdByParams(string $params): ?int
    {
        if ($params === '') {
            return null;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('o.id'))
            ->from($db->quoteName('#__gridbox_store_orders', 'o'))
            ->join('INNER', $db->quoteName('#__gridbox_store_orders_payment', 'p'), 'p.order_id = o.id')
            ->where($db->quoteName('o.params') . ' = ' . $db->quote($params))
            ->where($db->quoteName('o.published') . ' = 0')
            ->where($db->quoteName('p.type') . ' = ' . $db->quote($this->type));
        $id = $db->setQuery($query, 0, 1)->loadResult();

        return $id ? (int) $id : null;
    }

    private function isSecureUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https';
    }

    private function getApiUrl(): string
    {
        return ($this->settings->params->environment ?? 'production') === 'sandbox' ? self::SANDBOX_API : self::API;
    }

    private function log(string $message): void
    {
        $id = $this->order->id ?? 0;
        static::writePaymentLog("CustomPay order $id: $message", self::LOG);
    }
}
