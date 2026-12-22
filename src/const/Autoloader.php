<?php
/**
 * Autoloader
 */

$map = [
    'requires' => [
        'Slimdown' => '/lib/jbroadway/',
        'errors' => '/ajax/',
        'mysql' => '/ajax/',
        'user' => '/ajax/',
    ],
    'classes' => [
        'Astrotomic\Twemoji\\' => '/lib/Astrotomic/',
        'Michelf\Markdown\\' => '/lib/Michelf/',
    ],
];

$loader = function (string $classname) use ($map) {
    foreach ($map['classes'] as $namespace => $dir) {
        if (strpos($classname, $namespace) === 0) {
            $relative_class = substr($classname, strlen($namespace));
            $file = $_SERVER['DOCUMENT_ROOT'] . $dir . str_replace('\\', '/', $relative_class) . '.php';

            if (file_exists($file)) {
                require_once $file;
                return;
            }
        }
    }

    foreach ($map['requires'] as $namespace => $dir) {
        $file = $_SERVER['DOCUMENT_ROOT'] . $dir . $namespace . '.php';

        if (file_exists($file)) {
            require_once $file;
            return;
        }
    }
};

spl_autoload_register($loader);
?>