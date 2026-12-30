#!/usr/bin/env php
<?php
/**
 * Tests for Places_Nearby::forSubscribers().
 *
 * A subscriber gets a block of four grid cells (two rows of two). A publisher is snapped to one cell, by
 * Places_Nearby::forPublishers(). Anyone who publishes within the subscriber's radius has to land in one of the
 * four cells, or the subscriber is never told. The width of a cell in degrees of longitude depends on its row's
 * latitude, so each row of the block needs its own longitude grid.
 *
 * The test needs a Qbix app that has the Places plugin, for its config, and does not touch the database.
 *
 * Usage: php tests/Nearby.php /path/to/app
 */
$appDir = isset($argv[1]) ? $argv[1] : getenv('APP_DIR');
if (!$appDir or !is_file($appDir . '/scripts/Q.inc.php')) {
	fwrite(STDERR, "Usage: php tests/Nearby.php /path/to/app (an app with scripts/Q.inc.php and the Places plugin)\n");
	exit(2);
}
require_once($appDir . '/scripts/Q.inc.php');

$passed = 0;
$failed = array();
function check($name, $actual, $expected)
{
	global $passed, $failed;
	if ($actual === $expected) {
		++$passed;
		return;
	}
	$failed[] = $name . ': got ' . json_encode($actual) . ', expected ' . json_encode($expected);
}

/** Great-circle distance in meters. */
function haversine($lat1, $lon1, $lat2, $lon2)
{
	$p1 = deg2rad($lat1);
	$p2 = deg2rad($lat2);
	$h = pow(sin(($p2 - $p1) / 2), 2) + cos($p1) * cos($p2) * pow(sin(deg2rad($lon2 - $lon1) / 2), 2);
	return 2 * 6371008.8 * asin(min(1, sqrt($h)));
}

/** The point at a distance and a bearing from another. */
function destination($lat, $lon, $bearing, $meters)
{
	$d = $meters / 6371008.8;
	$p1 = deg2rad($lat);
	$p2 = asin(sin($p1) * cos($d) + cos($p1) * sin($d) * cos($bearing));
	$l2 = deg2rad($lon) + atan2(sin($bearing) * sin($d) * cos($p1), cos($d) - sin($p1) * sin($p2));
	return array(rad2deg($p2), rad2deg($l2));
}

/**
 * Places_Nearby::forSubscribers() as it was before the fix, kept here to show that the test can fail:
 * both rows of the block take their longitudes from the grid of the subscriber's own row.
 */
function forSubscribersBefore($latitude, $longitude, $meters, $experienceId = 'main')
{
	list($latQuantized, $longQuantized, $latGrid, $longGrid)
		= Places::quantize($latitude, $longitude, $meters * 2);
	$latOffset = ($latitude - $latQuantized) / $latGrid;
	$longOffset = ($longitude - $longQuantized) / $longGrid;
	$latBase = ($latOffset >= 0.5) ? $latQuantized + $latGrid : $latQuantized;
	$longBase = ($longOffset >= 0.5) ? $longQuantized + $longGrid : $longQuantized;
	$result = array();
	for ($i = 0; $i <= 1; $i++) {
		for ($j = 0; $j <= 1; $j++) {
			$name = Places_Nearby::streamName($latBase - $i * $latGrid, $longBase - $j * $longGrid, $meters, $experienceId);
			$result[$name] = true;
		}
	}
	return $result;
}

$meterTiers = Q_Config::expect('Places', 'nearby', 'meters');
$cities = array(
	'New York' => array(40.7128, -74.0060),
	'Los Angeles' => array(34.0522, -118.2437),
	'Oslo' => array(59.9139, 10.7522),
	'Quito' => array(-0.1807, -78.4678),
	'Sydney' => array(-33.8688, 151.2093),
	'Reykjavik' => array(64.1466, -21.9426),
	'Singapore' => array(1.3521, 103.8198)
);
// Publishers are placed within this share of the radius. The block is made of cells whose size is set by
// the latitude of their bottom edge, so at the very edge of a large circle in the far north a sliver can
// fall outside it, and the test does not ask for that.
$reach = 0.9;
$pairsPerCity = 200;
mt_srand(20261223);
function unit() { return mt_rand() / mt_getrandmax(); }

// 1. The block is four cells, in two rows of two, and contains the subscriber's own cell
$shapeChecks = 0;
$meters = 5000;
foreach ($cities as $name => $c) {
	for ($k = 0; $k < 40; $k++) {
		$lat = $c[0] + (unit() - 0.5) * 2;
		$lon = $c[1] + (unit() - 0.5) * 2;
		$block = Places_Nearby::forSubscribers($lat, $lon, $meters);
		check("$name block has four cells", count($block), 4);
		$rows = array();
		foreach ($block as $streamName => $info) {
			$rows[(string)round($info['latitude'], 9)][] = $info['longitude'];
		}
		check("$name block has two rows", count($rows), 2);
		$rowLats = array_keys($rows);
		sort($rowLats);
		list(, , $latGrid) = Places::quantize($lat, $lon, $meters * 2);
		check("$name rows are one cell apart", abs(($rowLats[1] - $rowLats[0]) - $latGrid) < 1e-9, true);
		foreach ($rows as $rowLat => $longs) {
			check("$name row has two cells", count($longs), 2);
			sort($longs);
			list(, , , $longGrid) = Places::quantize((float)$rowLat + $latGrid / 2, $lon, $meters * 2);
			check("$name cells of a row are one cell wide apart", abs(($longs[1] - $longs[0]) - $longGrid) < 1e-9, true);
		}
		// the cell the subscriber stands in is one of the four
		$own = Places_Nearby::forPublishers($lat, $lon, array($meters));
		check("$name block holds the subscriber's own cell", isset($block[key($own)]), true);
		// every cell of the block is the cell forPublishers gives for a point in the middle of it
		foreach ($block as $streamName => $info) {
			list(, , , $gLon) = Places::quantize($info['latitude'] + $latGrid / 2, $info['longitude'], $meters * 2);
			$middle = Places_Nearby::forPublishers($info['latitude'] + $latGrid / 2, $info['longitude'] + $gLon / 2, array($meters));
			check("$name cell $streamName is a publisher cell", isset($middle[$streamName]), true);
			++$shapeChecks;
		}
	}
}

// 2. Everyone who publishes within the radius is found, for every tier and city
$found = 0;
$missed = array();
$missedBefore = 0;
$pairs = 0;
foreach ($meterTiers as $meters) {
	foreach ($cities as $name => $c) {
		for ($k = 0; $k < $pairsPerCity; $k++) {
			$lat = $c[0] + (unit() - 0.5) * 2;
			$lon = $c[1] + (unit() - 0.5) * 2;
			$distance = $reach * $meters * sqrt(unit());
			list($pLat, $pLon) = destination($lat, $lon, unit() * 2 * M_PI, $distance);
			$publisher = key(Places_Nearby::forPublishers($pLat, $pLon, array($meters)));
			$block = Places_Nearby::forSubscribers($lat, $lon, $meters);
			++$pairs;
			if (isset($block[$publisher])) {
				++$found;
			} else {
				$missed[] = "$name $meters m, " . round(haversine($lat, $lon, $pLat, $pLon)) . " m apart";
			}
			if (!isset(forSubscribersBefore($lat, $lon, $meters)[$publisher])) {
				++$missedBefore;
			}
		}
	}
}
check("a publisher within $reach of the radius is in the block ($pairs pairs, misses: " . implode('; ', array_slice($missed, 0, 3)) . ")", count($missed), 0);
check("the test can fail: the block before the fix missed some of the $pairs pairs", $missedBefore > 0, true);

// 3. The cells are the same on every call, and a tier outside the config is refused
check('same cells on a second call', array_keys(Places_Nearby::forSubscribers(40.7, -74.0, 5000)), array_keys(Places_Nearby::forSubscribers(40.7, -74.0, 5000)));
$refused = false;
try {
	Places_Nearby::forSubscribers(40.7, -74.0, 1234);
} catch (Q_Exception $e) {
	$refused = true;
}
check('a distance that is not in the config is refused', $refused, true);

// 4. The cells on both sides of the equator and of the prime meridian
foreach (array(array(0.0005, 0.0005), array(-0.0005, -0.0005), array(0.0005, -0.0005), array(-0.0005, 0.0005)) as $point) {
	$block = Places_Nearby::forSubscribers($point[0], $point[1], 1000);
	check('four cells at (' . implode(', ', $point) . ')', count($block), 4);
	$here = key(Places_Nearby::forPublishers($point[0], $point[1], array(1000)));
	check('own cell at (' . implode(', ', $point) . ')', isset($block[$here]), true);
}

echo "$passed passed, " . count($failed) . " failed ($pairs pairs, $shapeChecks cells; before the fix $missedBefore of the pairs missed)\n";
foreach ($failed as $f) {
	echo "  FAILED $f\n";
}
exit($failed ? 1 : 0);
