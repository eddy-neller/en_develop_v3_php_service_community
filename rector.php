<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Catch_\ThrowWithPreviousExceptionRector;
use Rector\CodeQuality\Rector\Class_\InlineConstructorDefaultToPropertyRector;
use Rector\CodeQuality\Rector\Empty_\SimplifyEmptyCheckOnEmptyArrayRector;
use Rector\CodingStyle\Rector\Catch_\CatchExceptionNameMatchingTypeRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPublicMethodParameterRector;
use Rector\DeadCode\Rector\FunctionLike\NarrowWideUnionReturnTypeRector;
use Rector\Doctrine\Set\DoctrineSetList;
use Rector\PHPUnit\CodeQuality\Rector\Class_\PreferPHPUnitThisCallRector;
use Rector\PHPUnit\CodeQuality\Rector\ClassMethod\AddInstanceofAssertForNullableInstanceRector;
use Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertEmptyNullableObjectToAssertInstanceofRector;
use Rector\PHPUnit\CodeQuality\Rector\MethodCall\WithCallbackIdenticalToStandaloneAssertsRector;
use Rector\PHPUnit\Set\PHPUnitSetList;
use Rector\Set\ValueObject\SetList;

return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->paths([
        __DIR__ . '/migrations',
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ]);

    // register a single rule
    $rectorConfig->rule(InlineConstructorDefaultToPropertyRector::class);

    // define sets of rules
    $rectorConfig->sets([
        DoctrineSetList::DOCTRINE_CODE_QUALITY,
        SetList::CODING_STYLE,
        SetList::CODE_QUALITY,
        SetList::DEAD_CODE,
        DoctrineSetList::ANNOTATIONS_TO_ATTRIBUTES,
        PHPUnitSetList::PHPUNIT_CODE_QUALITY,
    ]);

    // Skip specific rule
    $rectorConfig->skip([
        __DIR__ . '/config',
        __DIR__ . '/src/Kernel.php',
        __DIR__ . '/tests/bootstrap.php',
        // Fichiers de recettes Flex, gardes identiques a l'amont : le pre-commit les soumet a Rector
        // quand ils figurent dans un commit (ici, le commit initial du service).
        __DIR__ . '/public/index.php',
        __DIR__ . '/.php-cs-fixer.dist.php',
        CatchExceptionNameMatchingTypeRector::class,
        ThrowWithPreviousExceptionRector::class,
        SimplifyEmptyCheckOnEmptyArrayRector::class,
        AddInstanceofAssertForNullableInstanceRector::class,
        AssertEmptyNullableObjectToAssertInstanceofRector::class,
        WithCallbackIdenticalToStandaloneAssertsRector::class,
        NarrowWideUnionReturnTypeRector::class,
        PreferPHPUnitThisCallRector::class,
        // Squelette : `forEvent()` n'a encore aucun bras de `match`, donc `$event` y parait inutilise
        // et Rector retirerait le parametre, cassant `CacheInvalidationMiddleware`. A retirer avec
        // le premier bounded context branche dans `DomainEventCacheTags`.
        RemoveUnusedPublicMethodParameterRector::class => [
            __DIR__ . '/src/Infrastructure/Adapter/Cache/DomainEventCacheTags.php',
        ],
    ]);
};
