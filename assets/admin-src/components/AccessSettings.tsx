import { CheckboxControl, RadioControl } from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { api } from '../api';
import { store } from '../store';
import type { SiteSettings } from '../types';

const ROLES = 'roles:';

interface AudienceProps {
	value: string;
	roles: SiteSettings[ 'reader_roles' ];
	onChange: ( value: string ) => void;
}

/**
 * Choose who may read a project.
 * @param root0
 * @param root0.value    Access rule.
 * @param root0.roles    Role names by slug.
 * @param root0.onChange Called with the new rule.
 */
export function AudienceField( { value, roles, onChange }: AudienceProps ) {
	const byRole = value.startsWith( ROLES );
	const selected = byRole
		? value.slice( ROLES.length ).split( ',' ).filter( Boolean )
		: [];

	return (
		<>
			<RadioControl
				label={ __( 'Who can read this project', 'itsmanzur-docs' ) }
				selected={ byRole ? ROLES : value || 'public' }
				options={ [
					{
						label: __( 'Everyone', 'itsmanzur-docs' ),
						value: 'public',
					},
					{
						label: __( 'Signed-in users', 'itsmanzur-docs' ),
						value: 'members',
					},
					{
						label: __( 'Only selected roles', 'itsmanzur-docs' ),
						value: ROLES,
					},
				] }
				onChange={ onChange }
			/>
			{ byRole && (
				<fieldset className="itsdz-role-list">
					<legend>{ __( 'Roles', 'itsmanzur-docs' ) }</legend>
					{ Object.entries( roles ).map( ( [ slug, name ] ) => (
						<CheckboxControl
							key={ slug }
							label={ name }
							checked={ selected.includes( slug ) }
							onChange={ ( checked: boolean ) =>
								onChange(
									ROLES +
										( checked
											? [ ...selected, slug ]
											: selected.filter(
													( item ) => item !== slug
											  )
										).join( ',' )
								)
							}
						/>
					) ) }
				</fieldset>
			) }
			{ value !== 'public' && (
				<p className="itsdz-settings-card-intro">
					{ __(
						'Visitors are asked to sign in. The project is left out of search engines, sitemaps, and llms.txt. People who manage documentation can always read it. Files in the Media Library stay reachable by their direct link.',
						'itsmanzur-docs'
					) }
				</p>
			) }
		</>
	);
}

/**
 * Choose which roles may manage documentation. Saved at once.
 * @param root0
 * @param root0.settings Site settings.
 * @param root0.onSaved  Called with the stored settings.
 */
export function ManagerRoles( {
	settings,
	onSaved,
}: {
	settings: SiteSettings;
	onSaved: ( settings: SiteSettings ) => void;
} ) {
	const [ saving, setSaving ] = useState( false );
	const { setNotice } = useDispatch( store );

	const toggle = async ( slug: string, checked: boolean ) => {
		setSaving( true );
		try {
			onSaved(
				await api.updateSettings( {
					manager_roles: settings.manager_roles
						.filter( ( role ) =>
							role.slug === slug ? checked : role.can_manage
						)
						.map( ( role ) => role.slug ),
				} )
			);
		} catch ( error ) {
			setNotice( {
				status: 'error',
				message: ( error as Error ).message,
			} );
		} finally {
			setSaving( false );
		}
	};

	return (
		<fieldset className="itsdz-role-list">
			<legend>
				{ __( 'Who can manage documentation', 'itsmanzur-docs' ) }
			</legend>
			<p>
				{ __(
					'These roles can write, publish, and delete documentation and change its settings.',
					'itsmanzur-docs'
				) }
			</p>
			{ settings.manager_roles.map( ( role ) => (
				<CheckboxControl
					key={ role.slug }
					label={ role.name }
					checked={ role.can_manage }
					disabled={ role.locked || saving }
					onChange={ ( checked: boolean ) =>
						void toggle( role.slug, checked )
					}
				/>
			) ) }
		</fieldset>
	);
}
