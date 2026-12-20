<?php

/**
 * @package        remoteMarkdown
 * @subpackage     remoteMarkdown.plugin
 * @author         Thomas Finnern <InsideTheMachine.de>
 * @copyright  (c) 2022-2026 Thomas Finnern
 * @license        GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Finnern\Plugin\Content\RemoteMarkdown\Extension\RemoteMarkdown;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;

return new class () implements ServiceProviderInterface {
    /**
     * Registers the service provider with a DI container.
     *
     * @param   Container  $container  The DI container.
     *
     * @return  void
     *
     * @since   4.3.0
     */
    public function register(Container $container): void
    {
        // Bundled libraries (league/commonmark and dependencies)
        require_once \dirname(__DIR__) . '/vendor/autoload.php';

        $container->set(
            PluginInterface::class,
            function (Container $container) {
                $plugin     = new RemoteMarkdown(
                    $container->get(DispatcherInterface::class),
                    (array)PluginHelper::getPlugin('content', 'remotemarkdown'));
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
