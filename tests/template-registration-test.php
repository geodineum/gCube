<?php
declare(strict_types=1);
// php tests/template-registration-test.php — a visitor's page view never runs the template registration (13 templates,
// ~5 s each on a degraded daemon): it only makes sure the hourly WP-cron event exists; the event registers.
define('ABSPATH', __DIR__ . '/');
define('GCUBE_DEBUG', false);
$hooks = []; $scheduled = []; $registered = 0; $transients = [];
function add_action($h, $cb, $p = 10, $a = 1) { $GLOBALS['hooks'][$h][$p][] = $cb; }
function add_filter($h, $cb, $p = 10, $a = 1) { add_action($h, $cb, $p, $a); }
function do_action($h, ...$args) { $hs = $GLOBALS['hooks'][$h] ?? []; ksort($hs); foreach ($hs as $cbs) { foreach ($cbs as $cb) { is_callable($cb) && $cb(...$args); } } }
function get_option($n, $d = false) { return $n === 'stylesheet' ? 'gcube' : $d; }
function wp_next_scheduled($h) { return $GLOBALS['scheduled'][$h] ?? false; }
function wp_schedule_event($t, $r, $h) { $GLOBALS['scheduled'][$h] = $t; return true; }
function wp_clear_scheduled_hook($h) { unset($GLOBALS['scheduled'][$h]); }
function set_transient($k, $v, $t) { $GLOBALS['transients'][$k] = $v; return true; }
function get_transient($k) { return $GLOBALS['transients'][$k] ?? false; }
function is_admin() { return false; } function wp_doing_cron() { return false; } function wp_doing_ajax() { return false; }
function gtemplate_gnode_keybased() { return new stdClass(); }
function gcube_register_templates_direct($g) { $GLOBALS['registered']++; return true; }
require __DIR__ . '/../inc/rendering/content-sync.php';
$pass = 0; $fail = 0;
function ok(string $w, bool $c): void { global $pass, $fail; $c ? $pass++ : $fail++; printf("  %-4s %s\n", $c ? 'ok' : 'FAIL', $w); }

do_action('init');
ok('a page view registers nothing itself', $registered === 0);
ok('it makes sure the hourly event is scheduled', isset($scheduled['gcube_register_tera_templates']));
$t = $scheduled['gcube_register_tera_templates'];
do_action('init'); do_action('init');
ok('later page views leave the schedule as it is', $registered === 0 && $scheduled['gcube_register_tera_templates'] === $t);
do_action('gcube_register_tera_templates');
ok('the cron event registers the templates', $registered === 1);
echo "== {$pass} ok, {$fail} failed\n"; exit($fail > 0 ? 1 : 0);
