'use strict';
var assert = require('assert');
var matchesMapRegion = require('../region_filter.js').matchesMapRegion;
assert.strictEqual(matchesMapRegion('Kazakhstan', 'central-asia'), true);
['Kazakhstan', 'Kyrgyzstan', 'Tajikistan', 'Turkmenistan', 'Uzbekistan'].forEach(function(country) {
    assert.strictEqual(matchesMapRegion(country, 'central-asia'), true);
    assert.strictEqual(matchesMapRegion(country, 'asia'), false);
});
assert.strictEqual(matchesMapRegion('China', 'asia'), true);
assert.strictEqual(matchesMapRegion('Germany', 'asia'), false);
assert.strictEqual(matchesMapRegion('United Kingdom', 'europe'), true);
assert.strictEqual(matchesMapRegion('United States', 'all'), true);
console.log('map region filter tests passed');
