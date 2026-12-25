/**
 * Internal dependencies
 */
const { setUpSite } = require( './utils' );

/**
 * Leaves the test site without anything from the tests.
 */
module.exports = () => setUpSite( {} );
