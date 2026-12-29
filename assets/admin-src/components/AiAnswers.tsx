import {
	Button,
	CheckboxControl,
	Notice,
	TextControl,
} from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import { store } from '../store';
import type { SiteSettings } from '../types';

interface Props {
	projectId: number;
	settings: SiteSettings;
	onSaved: ( settings: SiteSettings ) => void;
}

/**
 * Turn AI answers on for a project and bound what they may cost.
 * @param root0
 * @param root0.projectId Current project.
 * @param root0.settings  Site settings.
 * @param root0.onSaved   Called with the stored settings.
 */
export function AiAnswers( { projectId, settings, onSaved }: Props ) {
	const { ai } = settings;
	const enabled = ai.projects.includes( projectId );
	const [ limit, setLimit ] = useState( String( ai.daily_limit ) );
	const [ model, setModel ] = useState( ai.model );
	const [ saving, setSaving ] = useState( false );
	const { setNotice } = useDispatch( store );

	const save = async (
		payload: Parameters< typeof api.updateSettings >[ 0 ]
	) => {
		setSaving( true );
		try {
			onSaved( await api.updateSettings( payload ) );
		} catch ( error ) {
			setNotice( {
				status: 'error',
				message: ( error as Error ).message,
			} );
		} finally {
			setSaving( false );
		}
	};

	if ( ! ai.supported ) {
		return (
			<p className="itsdz-settings-card-intro">
				{ __(
					'Readers can ask questions and get a short answer with links to your articles. This needs WordPress 7.0 or newer with AI features allowed.',
					'itsmanzur-docs'
				) }
			</p>
		);
	}

	const changed =
		limit !== String( ai.daily_limit ) || model.trim() !== ai.model;

	return (
		<>
			<p className="itsdz-settings-card-intro">
				{ __(
					'Readers can ask a question in the search box and get a short answer with links to the articles it came from. The question and the matching articles are sent to the AI provider you connected, which may charge you.',
					'itsmanzur-docs'
				) }
			</p>
			{ ! ai.ready && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'No AI provider that can write text is connected yet.',
						'itsmanzur-docs'
					) }{ ' ' }
					<a href={ ai.connectors_url }>
						{ __( 'Open Connectors', 'itsmanzur-docs' ) }
					</a>
				</Notice>
			) }
			{ ai.last_error && (
				<Notice status="error" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: error message from the AI provider. */
						__( 'The last answer failed: %s', 'itsmanzur-docs' ),
						ai.last_error
					) }
				</Notice>
			) }
			<CheckboxControl
				label={ __(
					'Answer questions in this project',
					'itsmanzur-docs'
				) }
				checked={ enabled }
				disabled={ saving || ( ! ai.ready && ! enabled ) }
				onChange={ ( checked: boolean ) =>
					void save( {
						ai_projects: checked
							? [ ...ai.projects, projectId ]
							: ai.projects.filter( ( id ) => id !== projectId ),
					} )
				}
			/>
			{ enabled && (
				<form
					onSubmit={ ( event ) => {
						event.preventDefault();
						void save( {
							ai_daily_limit: Math.max( 0, Number( limit ) || 0 ),
							ai_model: model.trim(),
						} );
					} }
				>
					<div className="itsdz-form-grid-2">
						<TextControl
							type="number"
							min={ 0 }
							label={ __(
								'New answers per day, whole site',
								'itsmanzur-docs'
							) }
							help={ sprintf(
								/* translators: %d: number of answers written today. */
								__(
									'%d used today. Repeated questions reuse a saved answer and do not count.',
									'itsmanzur-docs'
								),
								ai.used_today
							) }
							value={ limit }
							onChange={ setLimit }
						/>
						<TextControl
							label={ __( 'Preferred model', 'itsmanzur-docs' ) }
							help={ __(
								'Optional model ID from your provider. When empty or unavailable, WordPress chooses one.',
								'itsmanzur-docs'
							) }
							value={ model }
							onChange={ setModel }
						/>
					</div>
					<Button
						type="submit"
						variant="secondary"
						disabled={ ! changed || saving }
						isBusy={ saving }
					>
						{ __( 'Save AI settings', 'itsmanzur-docs' ) }
					</Button>
				</form>
			) }
		</>
	);
}
