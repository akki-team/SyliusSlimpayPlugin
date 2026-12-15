<?php

declare(strict_types=1);

// Vendor local s'il existe, sinon celui du projet Sylius 2 hôte (conteneur, lu sans écriture).
$autoload = is_file(__DIR__ . '/../vendor/autoload.php') ? __DIR__ . '/../vendor/autoload.php' : '/app/vendor/autoload.php';

$loader = require $autoload;
// En tête : le projet hôte embarque déjà une copie du greffon dans son vendor.
$loader->addPsr4('Akki\\SyliusSlimpayPlugin\\', __DIR__ . '/../src', true);
$loader->addPsr4('Akki\\SyliusSlimpayPlugin\\Tests\\', __DIR__, true);
