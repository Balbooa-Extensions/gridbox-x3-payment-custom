<?php
namespace Joomla\Plugin\GridboxIntegrations\CustomPay\Extension;

defined('_JEXEC') or die;

use Balbooa\Component\Gridbox\Administrator\Helper\Integrations\DTO\CustomPluginsProviders;
use Balbooa\Component\Gridbox\Administrator\Helper\Integrations\Enums\IntegrationTypes;
use Balbooa\Component\Gridbox\Administrator\Helper\Integrations\Traits\HasGridboxIntegrationPluginMethods;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;

final class CustomPay extends CMSPlugin implements SubscriberInterface
{
    use HasGridboxIntegrationPluginMethods;

    protected function getProviders(): CustomPluginsProviders
    {
        return new CustomPluginsProviders(
            'custompay',
            'CustomPay',
            IntegrationTypes::Payment->value,
            CustomPaySettings::class,
            CustomPayPayment::class
        );
    }
}
