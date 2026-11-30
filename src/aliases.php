<?php

// The package was moved from the Outl1ne namespace to Versioon in 10.0. The old names still work until 11.0.
spl_autoload_register(function (string $alias) {
    $prefix = 'Outl1ne\\MenuBuilder\\';
    if (!str_starts_with($alias, $prefix)) return;

    $class = 'Versioon\\MenuBuilder\\' . substr($alias, strlen($prefix));
    if (!class_exists($class) && !interface_exists($class) && !trait_exists($class)) return;

    @trigger_error("$alias is deprecated and will be removed in nova-menu-builder 11.0, use $class instead.", E_USER_DEPRECATED);
    class_alias($class, $alias);
});
