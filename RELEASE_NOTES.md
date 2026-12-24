# Places release notes

## Changes made for the Calendars app (December 2026)

These changes sit on top of upstream commit `a0c3424`.

### Fixed

- `Places_Nearby::forSubscribers()` took the longitude grid from the subscriber's own row and used it for both rows of the 2x2 block. A publisher in the other row snaps to longitudes from that row's own grid, so its stream name was not one of the four. In a test of 12,600 pairs in seven cities and nine distance tiers, with the publisher within 90 percent of the radius of the subscriber, 2,075 pairs missed, which is 16 percent of them; with the fix none missed. Each row now takes its longitude grid from its own latitude, and rows are counted as whole numbers so that their latitudes are computed the way `Places::quantize()` computes them.
  - The cells of the subscriber's own row are the ones the old code returned. The cells of the other row have new longitudes, so their stream names change. A subscription made under an old name is no longer in the block, and the subscriber has to subscribe again.
  - A publisher right at the edge of the circle can still fall just outside the block, in a few cases in a thousand at 100 km far from the equator (7 of 800 in Reykjavik), because a cell's size is set by the latitude of its bottom edge.

### Added

- `tests/Nearby.php`, run with `php tests/Nearby.php /path/to/app`. It needs only the app's Places config, not the database.
