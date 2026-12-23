<?php
namespace Joomla\Plugin\GridboxIntegrations\CustomPay\Extension;

defined('_JEXEC') or die;

use Balbooa\Component\Gridbox\Site\Payments\Contracts\PaymentSettings;

class CustomPaySettings extends PaymentSettings
{
    public function getFields(): array
    {
        return [
            'secret_key' => ['label' => 'Secret Key', 'type' => 'password'],
            'environment' => [
                'label' => 'Environment',
                'type' => 'select',
                'options' => ['production' => 'Production', 'sandbox' => 'Sandbox'],
            ],
        ];
    }
}
