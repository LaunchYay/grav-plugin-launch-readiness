<?php

namespace Grav\Plugin;

use Grav\Common\Plugin;

/**
 * The check itself is a command: bin/plugin launch-readiness check
 * Nothing runs while visitors read the site.
 */
class LaunchReadinessPlugin extends Plugin
{
    /**
     * @return array
     */
    public static function getSubscribedEvents(): array
    {
        return [];
    }
}
