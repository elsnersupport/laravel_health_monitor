<?php

namespace Elsner\HealthMonitor\Exceptions;

use RuntimeException;

class PackageNotFoundException extends RuntimeException
{
    /**
     * @param  string  $package
     * @return static
     */
    public static function for($package)
    {
        return new static(
            sprintf('Package "%s" was not found on Packagist. Check the vendor/package spelling.', $package)
        );
    }
}
