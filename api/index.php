<?php
// Vercel entry point (vercel-php runtime). Every request that is not a file in public/ arrives here,
// see vercel.json; the site itself is the same public/index.php that runs on shared hosting.
require __DIR__ . '/../public/index.php';
