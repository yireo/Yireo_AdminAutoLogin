<?php declare(strict_types=1);

namespace Yireo\AdminAutoLogin\Test\Integration;

use Magento\Backend\App\AbstractAction;
use Magento\Framework\Interception\DefinitionInterface;
use Magento\Framework\Interception\PluginListInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

class PluginAreaTest extends TestCase
{
    private const PLUGIN_NAME = 'Yireo_AdminAutoLogin::autoLogin';

    #[AppArea('adminhtml')]
    public function testAdminDispatchDoesNotRegisterAnAutomaticLoginPlugin(): void
    {
        $this->assertNotContains(self::PLUGIN_NAME, $this->getDispatchPluginNames());
    }

    #[AppArea('frontend')]
    public function testPluginIsNotActiveInFrontendArea(): void
    {
        $this->assertNotContains(self::PLUGIN_NAME, $this->getDispatchPluginNames());
    }

    #[AppArea('webapi_rest')]
    public function testPluginIsNotActiveInWebapiRestArea(): void
    {
        $this->assertNotContains(self::PLUGIN_NAME, $this->getDispatchPluginNames());
    }

    #[AppArea('crontab')]
    public function testPluginIsNotActiveInCrontabArea(): void
    {
        $this->assertNotContains(self::PLUGIN_NAME, $this->getDispatchPluginNames());
    }

    /**
     * @return string[]
     */
    private function getDispatchPluginNames(): array
    {
        $pluginList = Bootstrap::getObjectManager()->get(PluginListInterface::class);
        $names = [];
        $code = '__self';
        do {
            $next = (array)$pluginList->getNext(AbstractAction::class, 'dispatch', $code);
            foreach ((array)($next[DefinitionInterface::LISTENER_BEFORE] ?? []) as $name) {
                $names[] = $name;
            }

            $code = $next[DefinitionInterface::LISTENER_AROUND] ?? null;
            if ($code) {
                $names[] = $code;
            }
        } while ($code);

        return $names;
    }
}
