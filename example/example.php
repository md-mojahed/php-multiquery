<?php

require __DIR__ . '/../vendor/autoload.php';

use Mojahed\Raw\Exceptions\MultiQueryException;
use Mojahed\Raw\MultiQuery;

try {
    [$attendances, $tickets] = MultiQuery::setConfig([
        'user' => 'root',
        'database' => 'tasks_db',
    ])->run([
        'SELECT id FROM attendances limit 10',
        'SELECT id FROM ticketss limit 10',
    ]);
    print_r($attendances);
    print_r($tickets);
} catch (MultiQueryException $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo "Failed Index: " . $e->getFailedIndex() . "\n";
    echo "Query Error: " . $e->getErrorString() . "\n";
    echo "Partial Results: " . print_r($e->getResults(), true) . "\n";
}