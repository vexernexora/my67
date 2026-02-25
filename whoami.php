<?php
header('Content-Type: text/plain; charset=utf-8');

echo "script_owner=" . get_current_user() . "\n";

if (function_exists('posix_geteuid')) {
  $uid = posix_geteuid();
  $gid = posix_getegid();
  echo "php_euid=$uid php_egid=$gid\n";
  $u = posix_getpwuid($uid);
  $g = posix_getgrgid($gid);
  echo "php_user=" . ($u['name'] ?? 'unknown') . "\n";
  echo "php_group=" . ($g['name'] ?? 'unknown') . "\n";
} else {
  echo "posix_* brak (ok)\n";
}

echo "path=" . __DIR__ . "\n";
