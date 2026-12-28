<?php

/**
 * Adds a country flag to the details shown next to people, for example in the
 * Streams/userChooser tool. Off unless Places/userChooser/flags is true, or
 * allowFlags is true and the client asked. Only the country is shared: it comes
 * from the location the person set, or else from their IP address.
 */
function Places_after_Streams_Avatar_details($params, &$details)
{
	$requested = Q::ifset($params, 'options', 'flags', null);
	$requested = isset($requested)
		? filter_var($requested, FILTER_VALIDATE_BOOLEAN)
		: null;
	$show = ($requested !== false) && (
		Q_Config::get('Places', 'userChooser', 'flags', false)
		|| ($requested && Q_Config::get('Places', 'userChooser', 'allowFlags', false))
	);
	if (!$show) {
		return;
	}
	$userIds = array();
	foreach ($params['userIds'] as $userId) {
		if (!Users::isCommunityId($userId)) {
			$userIds[] = $userId;
		}
	}
	if (!$userIds) {
		return;
	}
	// everyone's locations in one query
	$streams = Streams_Stream::select()->where(array(
		'publisherId' => $userIds,
		'name' => array('Places/user/location', 'Places/user/location/ip')
	))->fetchDbRows();
	$found = array();
	foreach ($streams as $stream) {
		$attribute = $stream->name === 'Places/user/location' ? 'country' : 'countryCode';
		$value = strtoupper((string)$stream->getAttribute($attribute));
		if (preg_match('/^[A-Z]{2}$/', $value)) {
			$found[$stream->publisherId][$stream->name] = $value;
		}
	}
	$codes = array();
	foreach ($found as $userId => $byName) {
		// what the person chose comes before what their IP address suggests
		$codes[$userId] = Q::ifset($byName, 'Places/user/location',
			Q::ifset($byName, 'Places/user/location/ip', null));
	}
	if (!$codes) {
		return;
	}
	$names = array();
	$countries = Places_Country::select()->where(array(
		'countryCode' => array_values(array_unique($codes))
	))->fetchDbRows();
	foreach ($countries as $country) {
		$names[$country->countryCode] = $country->englishName;
	}
	foreach ($codes as $userId => $code) {
		// the flag emoji is the two letters as "regional indicator" characters
		$details[$userId]['flag'] = mb_chr(0x1F1E6 + ord($code[0]) - 65, 'UTF-8')
			. mb_chr(0x1F1E6 + ord($code[1]) - 65, 'UTF-8');
		$details[$userId]['country'] = Q::ifset($names, $code, $code);
	}
}
