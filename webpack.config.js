/**
 * Build configuration.
 *
 * Applications live in two places: src/<app>/ for the core admin screens, and
 * modules/<module>/src/ for the screen a module owns. Both compile to
 * build/<name>/index.js, which is the path Assets::enqueue_app() looks for,
 * so a new module screen needs a directory and no change to this file.
 *
 * Every entry is built on its own. No screen shares a bundle with another, so a
 * module only ever loads its own JavaScript and its own stylesheet.
 *
 * Code shared between screens lives in src/ and is imported as @pagecore/...,
 * which keeps a module's imports readable however deep the file sits.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

const srcDir = path.resolve( __dirname, 'src' );
const modulesDir = path.resolve( __dirname, 'modules' );

/**
 * Immediate subdirectories of a path, as [ name, absolute path ] pairs.
 *
 * @param {string} base Directory to read.
 * @return {Array[]} One pair per subdirectory, empty when base does not exist.
 */
const subdirectories = ( base ) => {
	if ( ! fs.existsSync( base ) ) {
		return [];
	}

	return fs
		.readdirSync( base, { withFileTypes: true } )
		.filter( ( item ) => item.isDirectory() )
		.map( ( item ) => [ item.name, path.join( base, item.name ) ] );
};

const entry = {};

/**
 * Add one entry, when the file it points at exists.
 *
 * @param {string} name Entry name, which becomes the build/ directory.
 * @param {string} file Absolute path to the entry file.
 */
const addEntry = ( name, file ) => {
	if ( fs.existsSync( file ) ) {
		entry[ `${ name }/index` ] = file;
	}
};

// Core screens: src/<app>/index.js.
subdirectories( srcDir ).forEach( ( [ name, dir ] ) =>
	addEntry( name, path.join( dir, 'index.js' ) )
);

/*
 * Module applications.
 *
 * modules/<module>/src/index.js          -> build/<module>/index.js
 * modules/<module>/src/<app>/index.js    -> build/<module>-<app>/index.js
 *
 * The first is the module's admin screen. The second is for a module that
 * loads code somewhere else as well, such as a panel in the block editor,
 * which must not be part of the screen's bundle.
 *
 * A folder with no class-<name>-module.php of its own is a group, such as
 * modules/editor-options/, and the modules inside it are read the same way.
 * The group's name is not part of the build name, so a module keeps its
 * build/ directory wherever it sits.
 */
const addModule = ( name, dir ) => {
	const moduleSrc = path.join( dir, 'src' );

	addEntry( name, path.join( moduleSrc, 'index.js' ) );

	subdirectories( moduleSrc ).forEach( ( [ app, appDir ] ) =>
		addEntry( `${ name }-${ app }`, path.join( appDir, 'index.js' ) )
	);
};

subdirectories( modulesDir ).forEach( ( [ name, dir ] ) => {
	if ( fs.existsSync( path.join( dir, `class-${ name }-module.php` ) ) ) {
		addModule( name, dir );

		return;
	}

	subdirectories( dir ).forEach( ( [ child, childDir ] ) =>
		addModule( child, childDir )
	);
} );

module.exports = {
	...defaultConfig,
	entry,
	resolve: {
		...defaultConfig.resolve,
		alias: {
			...defaultConfig.resolve?.alias,
			'@pagecore': srcDir,
		},
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname, 'build' ),
	},
};
