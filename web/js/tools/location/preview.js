(function (Q, $, window, undefined) {

	/**
	 * @module Places-tools
	 */

	/**
	 * @class Places location preview
	 * @constructor
	 * @param {Object} [options] this object contains function parameters
	 */
	Q.Tool.define("Places/location/preview", "Streams/preview", function (options, preview) {
		this.preview = preview;
		preview.state.onRefresh.add(this.refresh.bind(this));

		Q.addStylesheet('{{Places}}/css/PlacesLocationPreview.css', { slotName: 'Places' });
	},
	{

	},
	{
		refresh: function (stream, onLoad) {
			var tool = this;

			Q.Template.render('Places/location/preview', {
				title: stream.fields.title,
				icon: Q.url('{{Places}}/img/icons/location/40.png'),
				address: stream.getAttribute('address'),
				directions: _directions(stream.getAttribute('latitude'), stream.getAttribute('longitude'))
			}, function (err, html) {
				if (err) return;

				Q.replace(tool.element, html);
				// Restore actions after async replace (Streams/preview.actions runs too early)
				tool.preview.actions();
				Q.handle(onLoad);
			});
		}
	});

	// Links that open the user's maps app with directions to the location
	function _directions(lat, lng) {
		if (lat == null || lng == null || lat === '' || lng === '') {
			return null;
		}
		var ll = encodeURIComponent(lat + ',' + lng);
		return {
			google: 'https://www.google.com/maps/dir/?api=1&destination=' + ll,
			apple: 'https://maps.apple.com/?daddr=' + ll
		};
	}

	Q.Template.set('Places/location/preview',
		'<div class="Places_location_preview Q_clearfix">'
		+ '<img src="{{icon}}" alt="icon" class="Places_location_preview_icon">'
		+ '<div class="Places_location_preview_contents">'
		+ '<h3>{{title}}</h3>'
		+ '<div class="Places_location_preview_address">{{address}}</div>'
		+ '{{#if directions}}<div class="Places_location_preview_directions">'
		+ '<a href="{{directions.google}}" target="_blank" rel="noopener">Directions</a>'
		+ '<a href="{{directions.apple}}" target="_blank" rel="noopener">Apple Maps</a>'
		+ '</div>{{/if}}'
		+ '</div></div>'
	);
})(Q, Q.jQuery, window);