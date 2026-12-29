<?php

require __DIR__ . '/../includes/init.php';

// The tests empty the database, so make sure it is not the real one
if (appConfig()['db_name'] !== 'donornest_test') {
    exit("Tests must run on the donornest_test database.\n");
}

function day(int $offset): MongoDB\BSON\UTCDateTime
{
    return new MongoDB\BSON\UTCDateTime(today()->modify("$offset days"));
}
