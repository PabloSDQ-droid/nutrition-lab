<?php

date_default_timezone_set('America/Guayaquil');

$con = new mysqli(
    getenv('DB_HOST') ?: 'db',
    getenv('DB_USER') ?: 'nutrition',
    getenv('DB_PASSWORD') ?: 'nutrition_local',
    getenv('DB_NAME') ?: 'nutrition'
);

$con->set_charset('utf8mb4');
