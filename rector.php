<?php

use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\MethodCall\RemoveNullArgOnNullDefaultParamRector;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/config',
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withPhpSets()
    ->withPreparedSets(deadCode: true, codeQuality: true)
    ->withSkip([
        SafeDeclareStrictTypesRector::class,
        // new StringCell($value, null): the style is optional on openspout 5 but required on 4, which is still supported.
        RemoveNullArgOnNullDefaultParamRector::class => [__DIR__.'/src/Export/Writers/XlsxExportWriter.php'],
    ]);
