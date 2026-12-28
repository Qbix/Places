(function (Q, $, window, undefined) {

/**
 * @module Places-tools
 */

/**
 * Chat extension that adds a "Location" item to the + menu of a Streams/chat.
 * It opens a dialog to share the user's current location or to choose a place.
 * The result is posted to the chat as a Places/location stream, which the
 * chat renders with Places/location/preview, including directions links.
 *
 * Registered in Places.js with Q.Streams.Chat.extensions.
 *
 * @class Places/location/chat
 * @constructor
 * @param {Object} [options]
 */
Q.Tool.define("Places/location/chat", ["Streams/chat"], function (options) {
	var tool = this;
	tool.chatTool = Q.Tool.from(this.element, "Streams/chat");

	// non logged user can't add any items to chat
	if (!Q.Users.loggedInUserId()) {
		return;
	}

	tool.chatTool.addMenuItem('location', {
		title: 'Location',
		emoji: '📍',
		className: 'Places_location_chat',
		weight: 10,
		handler: function () {
			tool.pick();
		}
	});
}, {}, {
	/**
	 * Opens the dialog with the ways to add a location
	 * @method pick
	 */
	pick: function () {
		var tool = this;
		var options = [
			{
				emoji: '📍', title: 'Share my location',
				handler: function () { tool.shareCurrent(); }
			},
			{
				emoji: '🔎', title: 'Choose a place',
				handler: function () { tool.choosePlace(); }
			}
		];
		var $list = $('<ul class="Places_location_chat_list"></ul>');
		Q.each(options, function (i, option) {
			$('<li class="Places_location_chat_item"></li>')
				.append($('<span class="Places_location_chat_emoji"></span>').text(option.emoji))
				.append($('<span class="Places_location_chat_title"></span>').text(option.title))
				.on(Q.Pointer.fastclick, function () {
					Q.Dialogs.pop();
					option.handler();
				})
				.appendTo($list);
		});
		Q.Dialogs.push({
			emoji: '📍',
			title: 'Location',
			className: 'Places_location_chat_dialog',
			content: $list
		});
	},
	/**
	 * Uses the browser geolocation to post the user's current position
	 * @method shareCurrent
	 */
	shareCurrent: function () {
		var tool = this;
		if (!navigator.geolocation) {
			return Q.alert('This device cannot share its location.');
		}
		navigator.geolocation.getCurrentPosition(function (position) {
			tool.post({
				latitude: position.coords.latitude,
				longitude: position.coords.longitude
			}, 'My location');
		}, function (error) {
			Q.alert(error && error.message || 'Could not get your location.');
		}, { enableHighAccuracy: true, timeout: 15000 });
	},
	/**
	 * Lets the user search for a place, then posts it
	 * @method choosePlace
	 */
	choosePlace: function () {
		var tool = this;
		Q.Places.Dialogs.location(function (coordinates) {
			if (!coordinates || coordinates.latitude == null || coordinates.longitude == null) {
				return; // dialog closed without choosing
			}
			tool.post({
				latitude: coordinates.latitude,
				longitude: coordinates.longitude,
				address: coordinates.address || coordinates.name || ''
			}, coordinates.name || coordinates.address);
		});
	},
	/**
	 * Creates a Places/location stream and relates it to the chat
	 * @method post
	 * @param {Object} attributes latitude, longitude and optional address
	 * @param {String} [title]
	 */
	post: function (attributes, title) {
		var tool = this;
		var chatState = tool.chatTool.state;
		var attrs = Q.extend({}, attributes);
		attrs.address = attrs.address
			|| (Number(attrs.latitude).toFixed(5) + ', ' + Number(attrs.longitude).toFixed(5));

		var $dummy = $("<div class='Streams_preview_dummy'>")
			.appendTo(tool.chatTool.$('.Streams_chat_messages'));

		Q.Streams.create({
			publisherId: Q.Users.loggedInUserId(),
			type:        'Places/location',
			title:       title || attrs.address,
			attributes:  JSON.stringify(attrs)
		}, function (err) {
			$dummy.remove();
			if (err) {
				return Q.alert(Q.firstErrorMessage(err));
			}
		}, {
			publisherId: chatState.publisherId,
			streamName:  chatState.streamName,
			type:        'Places/location'
		});
	}
});

})(Q, Q.jQuery, window);
