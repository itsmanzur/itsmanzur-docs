import { Button, Card, CardBody } from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import { store } from '../store';
import type { MigrationStatus } from '../types';

export function MigrationCard() {
	const [ status, setStatus ] = useState< MigrationStatus | null >( null );
	const [ running, setRunning ] = useState( false );
	const { setNotice, setProjects } = useDispatch( store );

	useEffect( () => {
		api.getMigration()
			.then( setStatus )
			.catch( () => undefined );
	}, [] );

	const run = async () => {
		setRunning( true );
		try {
			let current: MigrationStatus;
			do {
				current = await api.runMigration();
				setStatus( current );
			} while ( current.remaining );

			setProjects( await api.listProjects() );
			setNotice( {
				status: 'success',
				message: __(
					'Migration finished. The new projects are drafts: switch to one, look it over, and publish it in Settings.',
					'itsmanzur-docs'
				),
			} );
		} catch ( error ) {
			setNotice( {
				status: 'error',
				message: ( error as Error ).message,
			} );
		} finally {
			setRunning( false );
		}
	};

	let text: string = __(
		'Looks for BetterDocs, weDocs, and EazyDocs content on this site. Nothing was found.',
		'itsmanzur-docs'
	);

	if ( status?.source ) {
		text = status.remaining
			? sprintf(
					/* translators: 1: plugin name, 2: number of articles. */
					_n(
						'Copy %2$d article from %1$s with its sections, tags, and order. The original stays as it is.',
						'Copy %2$d articles from %1$s with their sections, tags, and order. The originals stay as they are.',
						status.remaining,
						'itsmanzur-docs'
					),
					status.source,
					status.remaining
			  )
			: sprintf(
					/* translators: 1: number of articles, 2: plugin name. */
					__(
						'All %1$d articles from %2$s have been copied.',
						'itsmanzur-docs'
					),
					status.total,
					status.source
			  );
	}

	return (
		<Card className="itsdz-settings-card">
			<CardBody>
				<div className="itsdz-settings-card-header">
					<span
						className="dashicons dashicons-migrate"
						aria-hidden="true"
					/>
					<h2>
						{ __( 'Move from another plugin', 'itsmanzur-docs' ) }
					</h2>
				</div>
				<p className="itsdz-transfer-desc">{ text }</p>
				{ !! status?.remaining && (
					<>
						<p className="itsdz-transfer-desc">
							{ __(
								'Keep the other plugin active until the copy is done. Its old links can then redirect to the new articles.',
								'itsmanzur-docs'
							) }
						</p>
						<div className="itsdz-transfer-action">
							<Button
								variant="primary"
								isBusy={ running }
								disabled={ running }
								onClick={ () => void run() }
							>
								{ running
									? sprintf(
											/* translators: 1: copied articles, 2: all articles. */
											__(
												'Copying… %1$d of %2$d',
												'itsmanzur-docs'
											),
											status.total - status.remaining,
											status.total
									  )
									: __( 'Start copying', 'itsmanzur-docs' ) }
							</Button>
						</div>
					</>
				) }
			</CardBody>
		</Card>
	);
}
