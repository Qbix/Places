<?php
/**
 * Script: Places/locationIP.php
 *
 * Usage:
 *   php Places/locationIP.php [--all] [--plugin=<plugin1> --plugin=<plugin2> ...]
 *
 * Examples:
 *   php Places/locationIP.php --all
 *   php Places/locationIP.php --plugin=Groups
 *
 * Description:
 *   Iterates through all users with a "Places/user/location/ip" stream,
 *   reads the most recent attributes (latitude, longitude, etc),
 *   and updates their main Places_Location stream by calling Places_Location::changed().
 */

$FROM_APP = defined('RUNNING_FROM_APP');
$argv = $_SERVER['argv'];
$count = count($argv);

$usage = "Usage: php {$argv[0]} " . ($FROM_APP ? '' : '<app_root> ') . '[--all] [--plugin=<plugin> ...]';

if (!$FROM_APP) {
	$usage .= PHP_EOL.PHP_EOL . '<app_root> must be a path to the application root directory';
}

$help = <<<EOT
Script to backfill user main locations from IP-based streams.

$usage

Options:
  --all                  Run for all configured Db connections.
  --plugin=<plugin_name> Run for a specific plugin (can be repeated).
  --help, -h, /?         Show this help.

EOT;

if (isset($argv[1]) && in_array($argv[1], ['--help', '/?', '-h', '-?', '/h'])) {
	die($help);
}

$longopts = ['plugin:', 'all'];
$options  = getopt('', $longopts);

$plugins = [];
if (isset($options['plugin'])) {
	$plugins = is_array($options['plugin']) ? $options['plugin'] : [$options['plugin']];
}

// Determine connections
$connections = !isset($options['all'])
	? Q_Config::get('Q', 'appInfo', 'connections', [])
	: array_keys(Q_Config::get('Db', 'connections', []));

$allPlugins = Q::plugins();
foreach ($connections as $c) {
	if ($c === '*') continue;
	$isPlugin = in_array($c, $allPlugins);
	if (!empty($plugins) && !in_array($c, $plugins)) {
		continue;
	}
	backfillLocations($c, $isPlugin);
}

echo "\nBackfill completed.\n";

/**
 * For each user, find their IP-based stream and update Places_Location
 */
function backfillLocations($plugin, $isPlugin = true) {
	echo "\nProcessing " . ($isPlugin ? "plugin" : "connection") . " $plugin ...\n";

	Db::connect($plugin);

	// Query all streams of type Places/user/location/ip
	$q = Streams_Stream::select()->where([
		'name' => 'Places/user/location/ip'
	]);
	$count = 0;
	foreach ($q->fetchDbRows() as $stream) {
		$userId = $stream->publisherId;
		$attrs  = $stream->getAttributes();

		if (empty($attrs['latitude']) || empty($attrs['longitude'])) {
			continue;
		}

		try {
			Places_Location::changed([
				'user'      => Users_User::fetch($userId),
				'source'    => 'ip',
				'latitude'  => $attrs['latitude'],
				'longitude' => $attrs['longitude'],
				'meters'    => Q_Config::get('Places', 'location', 'ip', 'meters', null),
				'joinNearby'=> 2
			]);
			$count++;
		} catch (Exception $e) {
			Q::log("Places/locationIP.php: Failed for user $userId: " . $e->getMessage(), 'warn');
		}
	}
	echo "Updated $count users from IP-based streams.\n";
}