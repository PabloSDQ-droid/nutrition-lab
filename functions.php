<?php

function apikey()
{
    $key = getenv('USDA_API_KEY');

    if ($key === false || trim($key) === '') {
        throw new RuntimeException('Falta configurar USDA_API_KEY.');
    }

    return $key;
}