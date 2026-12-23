<?php declare(strict_types=1);

namespace Yireo\AdminAutoLogin\Test\Integration\Traits;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\State;
use Magento\TestFramework\Helper\Bootstrap;
use Yireo\AdminAutoLogin\Config\Config;

trait CreatesAutoLoginConfig
{
    private function createConfig(
        string $username,
        mixed $enabled = true,
        string $mode = State::MODE_DEVELOPER,
        mixed $allowedIps = null
    ): Config {
        $objectManager = Bootstrap::getObjectManager();

        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $values = [
            'yireo_admin_autologin/enabled' => $enabled,
            'yireo_admin_autologin/username' => $username,
            'yireo_admin_autologin/allowed_ips' => $allowedIps,
        ];
        $deploymentConfig->method('get')->willReturnCallback(
            fn ($key = null, $defaultValue = null) => $values[$key] ?? $defaultValue
        );

        return $objectManager->create(Config::class, [
            'deploymentConfig' => $deploymentConfig,
            'appState' => $objectManager->create(State::class, ['mode' => $mode]),
        ]);
    }
}
