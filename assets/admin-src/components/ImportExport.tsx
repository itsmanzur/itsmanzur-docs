import { Button, Card, CardBody, Spinner } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import { store } from '../store';
import type { Project, Section } from '../types';
import { MigrationCard } from './MigrationCard';

export function ImportExport( { project }: { project: Project } ) {
	const { setArticles, setNotice, setSections } = useDispatch( store );
	const articles = useSelect(
		( select ) => select( store ).getArticles(),
		[]
	);
	const [ busy, setBusy ] = useState( false );

	const refresh = async () => {
		const [ nextArticles, nextSections ] = await Promise.all( [
			api.listArticles( project.id ),
			api.listSections(),
		] );
		setArticles( nextArticles );
		setSections( nextSections );
	};

	// New sections follow the existing ones in the order of their folders.
	const keepFolderOrder = async ( paths: string[][] ) => {
		const names = paths.map( ( path ) => path.join( '/' ) );
		const current = await api.listSections();
		const byId = new Map( current.map( ( item ) => [ item.id, item ] ) );
		const pathOf = ( section?: Section ): string =>
			section
				? [ pathOf( byId.get( section.parent ) ), section.name ]
						.filter( Boolean )
						.join( '/' )
				: '';
		const rank = ( section: Section ) => {
			if ( section.meta?._itsdz_section_order || ! names.length ) {
				return -1;
			}
			const path = pathOf( section );
			return names.findIndex(
				( name ) => name === path || name.startsWith( `${ path }/` )
			);
		};
		const ranked = [ ...current ].sort(
			( left, right ) => rank( left ) - rank( right )
		);

		if ( names.length ) {
			await api.reorderSections( ranked.map( ( item ) => item.id ) );
		}
	};

	const importedMessage = ( count: number ) =>
		sprintf(
			/* translators: %d: number of articles. */
			_n(
				'%d article imported as a draft.',
				'%d articles imported as drafts.',
				count,
				'itsmanzur-docs'
			),
			count
		);

	const exportJson = async () => {
		setBusy( true );
		try {
			await api.downloadExport( project.id );
			setNotice( {
				status: 'success',
				message: __(
					'Export downloaded successfully.',
					'itsmanzur-docs'
				),
			} );
		} catch ( error ) {
			setNotice( {
				status: 'error',
				message:
					error instanceof Error
						? error.message
						: __( 'Export failed.', 'itsmanzur-docs' ),
			} );
		} finally {
			setBusy( false );
		}
	};

	const importJson = async ( file: File ) => {
		setBusy( true );
		try {
			const payload = JSON.parse( await file.text() ) as {
				articles?: Record< string, unknown >[];
			};
			if ( ! Array.isArray( payload.articles ) ) {
				throw new Error(
					__(
						'This is not a valid Nirdeshio export file.',
						'itsmanzur-docs'
					)
				);
			}
			const result = await api.importArticles(
				project.id,
				payload.articles
			);
			await refresh();
			setNotice( {
				status: 'success',
				message: importedMessage( result.created ),
			} );
		} catch ( error ) {
			setNotice( {
				status: 'error',
				message:
					error instanceof Error
						? error.message
						: __( 'Import failed.', 'itsmanzur-docs' ),
			} );
		} finally {
			setBusy( false );
		}
	};

	const importMarkdown = async ( files: File[] ) => {
		setBusy( true );
		try {
			const { articlesFromMarkdown } = await import(
				/* webpackChunkName: "markdown" */
				'../markdownImport'
			);
			const imported = articlesFromMarkdown(
				await Promise.all(
					files
						.filter( ( file ) =>
							/\.(md|markdown|mdx)$/i.test( file.name )
						)
						.map( async ( file ) => ( {
							path: file.webkitRelativePath || file.name,
							text: await file.text(),
						} ) )
				)
			);

			if ( ! imported.length ) {
				throw new Error(
					__( 'No Markdown files were found.', 'itsmanzur-docs' )
				);
			}

			// Small requests stay below the upload limits of shared hosts.
			for ( let start = 0; start < imported.length; start += 25 ) {
				await api.importArticles(
					project.id,
					imported
						.slice( start, start + 25 )
						.map( ( { relativeLinks, ...article } ) => ( {
							...article,
							menu_order: articles.length + article.menu_order,
						} ) )
				);
			}

			await keepFolderOrder(
				imported.flatMap( ( { sections } ) => sections )
			);
			await refresh();
			const links = imported.reduce(
				( sum, article ) => sum + article.relativeLinks,
				0
			);
			setNotice( {
				status: 'success',
				message: [
					importedMessage( imported.length ),
					links
						? sprintf(
								/* translators: %d: number of links and images. */
								_n(
									'%d link or image points to a local file and needs a new address.',
									'%d links or images point to local files and need new addresses.',
									links,
									'itsmanzur-docs'
								),
								links
						  )
						: '',
				].join( ' ' ),
			} );
		} catch ( error ) {
			setNotice( {
				status: 'error',
				message:
					error instanceof Error
						? error.message
						: __( 'Markdown import failed.', 'itsmanzur-docs' ),
			} );
		} finally {
			setBusy( false );
		}
	};

	return (
		<div className="itsdz-transfer-container">
			<div className="itsdz-settings-header">
				<div>
					<h1>
						{ __(
							'Import & Export Documentation',
							'itsmanzur-docs'
						) }
					</h1>
					<p>
						{ __(
							'Backup your documentation project or restore content from a JSON export.',
							'itsmanzur-docs'
						) }
					</p>
				</div>
			</div>

			<div className="itsdz-transfer-grid">
				<Card className="itsdz-settings-card">
					<CardBody>
						<div className="itsdz-settings-card-header">
							<span
								className="dashicons dashicons-download"
								aria-hidden="true"
							/>
							<h2>
								{ __(
									'Export Documentation',
									'itsmanzur-docs'
								) }
							</h2>
						</div>
						<p className="itsdz-transfer-desc">
							{ __(
								'Download a portable JSON backup containing all articles, sections, tags, and structure.',
								'itsmanzur-docs'
							) }
						</p>
						<div className="itsdz-transfer-action">
							<Button
								variant="primary"
								onClick={ () => void exportJson() }
								disabled={ busy }
							>
								{ busy && <Spinner /> }{ ' ' }
								<span
									className="dashicons dashicons-download"
									aria-hidden="true"
									style={ { marginInlineEnd: '6px' } }
								/>
								{ __(
									'Download JSON Backup',
									'itsmanzur-docs'
								) }
							</Button>
						</div>
					</CardBody>
				</Card>

				<Card className="itsdz-settings-card">
					<CardBody>
						<div className="itsdz-settings-card-header">
							<span
								className="dashicons dashicons-upload"
								aria-hidden="true"
							/>
							<h2>
								{ __(
									'Import Documentation',
									'itsmanzur-docs'
								) }
							</h2>
						</div>
						<p className="itsdz-transfer-desc">
							{ __(
								'Restore or merge articles into this project. Imported articles are created as drafts for safety.',
								'itsmanzur-docs'
							) }
						</p>
						<div className="itsdz-transfer-action">
							<label
								className="itsdz-file-button"
								htmlFor="itsdz-import-file"
							>
								<span
									className="dashicons dashicons-upload"
									aria-hidden="true"
									style={ { marginInlineEnd: '6px' } }
								/>
								<span>
									{ busy
										? __( 'Importing…', 'itsmanzur-docs' )
										: __(
												'Choose JSON File',
												'itsmanzur-docs'
										  ) }
								</span>
								<input
									id="itsdz-import-file"
									type="file"
									accept="application/json,.json"
									disabled={ busy }
									onChange={ ( event ) => {
										const file = event.target.files?.[ 0 ];
										if ( file ) {
											void importJson( file );
										}
									} }
								/>
							</label>
						</div>
					</CardBody>
				</Card>

				<Card className="itsdz-settings-card">
					<CardBody>
						<div className="itsdz-settings-card-header">
							<span
								className="dashicons dashicons-media-text"
								aria-hidden="true"
							/>
							<h2>
								{ __( 'Import Markdown', 'itsmanzur-docs' ) }
							</h2>
						</div>
						<p className="itsdz-transfer-desc">
							{ __(
								'Turn Markdown files into draft articles. Choose a folder to keep its structure: subfolders become sections, and title, order, and tags are read from front matter.',
								'itsmanzur-docs'
							) }
						</p>
						<div className="itsdz-transfer-action">
							<label
								className="itsdz-file-button"
								htmlFor="itsdz-import-markdown"
							>
								<span>
									{ busy
										? __( 'Importing…', 'itsmanzur-docs' )
										: __(
												'Choose files',
												'itsmanzur-docs'
										  ) }
								</span>
								<input
									id="itsdz-import-markdown"
									type="file"
									multiple
									accept=".md,.markdown,.mdx,text/markdown"
									disabled={ busy }
									onChange={ ( event ) => {
										const files = Array.from(
											event.target.files ?? []
										);
										event.target.value = '';
										if ( files.length ) {
											void importMarkdown( files );
										}
									} }
								/>
							</label>
							<label
								className="itsdz-file-button"
								htmlFor="itsdz-import-folder"
							>
								<span>
									{ busy
										? __( 'Importing…', 'itsmanzur-docs' )
										: __(
												'Choose a folder',
												'itsmanzur-docs'
										  ) }
								</span>
								<input
									id="itsdz-import-folder"
									type="file"
									multiple
									{ ...{ webkitdirectory: '' } }
									disabled={ busy }
									onChange={ ( event ) => {
										const files = Array.from(
											event.target.files ?? []
										);
										event.target.value = '';
										if ( files.length ) {
											void importMarkdown( files );
										}
									} }
								/>
							</label>
						</div>
					</CardBody>
				</Card>

				<MigrationCard />
			</div>
		</div>
	);
}
