/**
 * Build the installable plugin package: npm run package
 *
 * Writes itsmanzur-docs.zip with forward-slash paths, so it installs on Linux
 * hosts whichever system it was built on. Windows' own "Compress-Archive"
 * writes backslashes, which WordPress on Linux cannot unpack into folders.
 */
const { execSync } = require( 'child_process' );
const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const AdmZip = require( 'adm-zip' );

const SLUG = 'itsmanzur-docs';
const root = path.resolve( __dirname, '..' );
const target = path.join( root, `${ SLUG }.zip` );
const contents = [
	`${ SLUG }.php`,
	'uninstall.php',
	'readme.txt',
	'wpml-config.xml',
	'build',
	'includes',
	'languages',
	'templates',
];

const header = fs.readFileSync( path.join( root, `${ SLUG }.php` ), 'utf8' );
const readme = fs.readFileSync( path.join( root, 'readme.txt' ), 'utf8' );
const versions = [
	header.match( /^ \* Version:\s*(\S+)/m )?.[ 1 ],
	header.match( /'ITSDZ_VERSION', '([^']+)'/ )?.[ 1 ],
	readme.match( /^Stable tag:\s*(\S+)/m )?.[ 1 ],
];

if ( new Set( versions ).size !== 1 || ! versions[ 0 ] ) {
	throw new Error( `Version numbers differ: ${ versions.join( ', ' ) }` );
}

for ( const entry of contents ) {
	if ( ! fs.existsSync( path.join( root, entry ) ) ) {
		throw new Error( `Missing "${ entry }". Run "npm run build" first.` );
	}
}

const stage = fs.mkdtempSync( path.join( os.tmpdir(), `${ SLUG }-` ) );

try {
	for ( const entry of [ ...contents, 'composer.json' ] ) {
		fs.cpSync( path.join( root, entry ), path.join( stage, entry ), {
			recursive: true,
		} );
	}

	// The package only needs the class loader, never the development tools.
	execSync(
		`${
			process.env.ITSDZ_COMPOSER || 'composer'
		} dump-autoload --no-dev --optimize --quiet`,
		{ cwd: stage, stdio: 'inherit' }
	);

	const zip = new AdmZip();
	const add = ( directory ) => {
		for ( const item of fs.readdirSync( directory, {
			withFileTypes: true,
		} ) ) {
			const full = path.join( directory, item.name );

			if ( item.isDirectory() ) {
				add( full );
			} else if ( ! item.name.startsWith( '.' ) ) {
				const name = path
					.relative( stage, full )
					.split( path.sep )
					.join( '/' );
				zip.addFile( `${ SLUG }/${ name }`, fs.readFileSync( full ) );
			}
		}
	};

	fs.rmSync( path.join( stage, 'composer.json' ) );
	add( stage );

	const invalid = zip
		.getEntries()
		.filter( ( entry ) => entry.entryName.includes( '\\' ) );

	if ( invalid.length ) {
		throw new Error( `Backslash in path: ${ invalid[ 0 ].entryName }` );
	}

	fs.rmSync( target, { force: true } );
	zip.writeZip( target );
	process.stdout.write(
		`${ SLUG }.zip ${ versions[ 0 ] }: ${ zip.getEntries().length } files\n`
	);
} finally {
	fs.rmSync( stage, { recursive: true, force: true } );
}
