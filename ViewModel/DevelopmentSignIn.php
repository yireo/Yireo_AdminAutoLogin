<?php declare(strict_types=1);

namespace Yireo\AdminAutoLogin\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Yireo\AdminAutoLogin\Config\Config;

class DevelopmentSignIn implements ArgumentInterface
{
    public function __construct(private readonly Config $config)
    {
    }

    public function isEnabled(): bool
    {
        return $this->config->isEnabled();
    }
}
