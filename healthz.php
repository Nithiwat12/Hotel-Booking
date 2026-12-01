<?php
// Lightweight health check for the hosting platform.
// Deliberately does NOT touch the database, so Neon can stay suspended
// and the check never fails because of a cold database.
header('Content-Type: text/plain; charset=utf-8');
echo 'ok';
