<?php

// Change to the directory's root name
define('BASE_URL', '/banking-system');

function url(string $path = ''): string
{
  return BASE_URL . '/' . ltrim($path, '/');
}
