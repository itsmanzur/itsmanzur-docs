import {
	Button,
	Card,
	CardBody,
	CheckboxControl,
	Spinner,
	TextareaControl,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { api } from '../api';
import { store } from '../store';
import type { HeaderLink, Project, SiteSettings } from '../types';
import { AudienceField, ManagerRoles } from './AccessSettings';
import { AiAnswers } from './AiAnswers';
import { getOnboardingStatus } from './onboarding/onboardingApi';

function parseLinks( raw: string | undefined ): HeaderLink[] {
	try {
		const parsed = JSON.parse( raw || '[]' ) as HeaderLink[];

		if ( ! Array.isArray( parsed ) ) {
			return [];
		}

		return parsed
			.filter( ( item ) => item?.label && item?.url )
			.slice( 0, 4 );
	} catch ( error ) {
		return [];
	}
}

function asFlag( value: string | undefined, fallback = true ): boolean {
	if ( value === '0' ) {
		return false;
	}

	if ( value === '1' ) {
		return true;
	}

	return fallback;
}

export function Settings( {
	project,
	onRerunWizard,
}: {
	project: Project;
	onRerunWizard: () => Promise< void >;
} ) {
	const projects = useSelect(
		( select ) => select( store ).getProjects(),
		[]
	);
	const { setProjects, setNotice } = useDispatch( store );
	const [ name, setName ] = useState( project.title );
	const [ slug, setSlug ] = useState(
		project.meta._itsdz_kb_slug_base || 'docs'
	);
	const [ color, setColor ] = useState(
		project.meta._itsdz_kb_brand_color || '#3858e9'
	);
	const [ themeMode, setThemeMode ] = useState(
		project.meta._itsdz_kb_theme_mode || 'system'
	);
	const [ template, setTemplate ] = useState(
		project.meta._itsdz_kb_template || 'clean'
	);
	const [ layoutMode, setLayoutMode ] = useState(
		project.meta._itsdz_kb_layout_mode || 'canvas'
	);
	const [ navStyle, setNavStyle ] = useState(
		project.meta._itsdz_kb_nav_style || 'accordion'
	);
	const [ intro, setIntro ] = useState( project.content || '' );
	const [ logoId, setLogoId ] = useState( project.meta._itsdz_kb_logo || 0 );
	const [ logoUrl, setLogoUrl ] = useState( '' );
	const [ showToc, setShowToc ] = useState(
		asFlag( project.meta._itsdz_kb_show_toc )
	);
	const [ showFeedback, setShowFeedback ] = useState(
		asFlag( project.meta._itsdz_kb_show_feedback )
	);
	const [ showRelated, setShowRelated ] = useState(
		asFlag( project.meta._itsdz_kb_show_related )
	);
	const [ showShare, setShowShare ] = useState(
		asFlag( project.meta._itsdz_kb_show_share )
	);
	const [ versions, setVersions ] = useState<
		{ id: number; name: string }[]
	>( [] );
	const [ defaultVersion, setDefaultVersion ] = useState(
		Number( project.meta._itsdz_kb_active_version ) || 0
	);
	const [ published, setPublished ] = useState(
		project.status === 'publish'
	);
	const [ access, setAccess ] = useState(
		project.meta._itsdz_kb_access || 'public'
	);
	const [ siteSettings, setSiteSettings ] = useState< SiteSettings | null >(
		null
	);
	const [ showPrint, setShowPrint ] = useState(
		asFlag( project.meta._itsdz_kb_show_print )
	);
	const [ customCss, setCustomCss ] = useState(
		project.meta._itsdz_kb_custom_css || ''
	);
	const [ headerLinks, setHeaderLinks ] = useState< HeaderLink[] >(
		parseLinks( project.meta._itsdz_kb_header_links )
	);
	const [ saving, setSaving ] = useState( false );
	const [ sampleExists, setSampleExists ] = useState( false );
	const [ sampleBusy, setSampleBusy ] = useState( false );
	const [ deleteDataOnUninstall, setDeleteDataOnUninstall ] =
		useState( false );
	const [ deleteDataSaving, setDeleteDataSaving ] = useState( false );
	const [ showPoweredBy, setShowPoweredBy ] = useState( false );
	const [ showPoweredBySaving, setShowPoweredBySaving ] = useState( false );
	const [ wizardBusy, setWizardBusy ] = useState( false );
	const [ analyticsOptIn, setAnalyticsOptIn ] = useState( false );
	const [ dropoff, setDropoff ] = useState< Record< string, number > >( {} );

	useEffect( () => {
		let cancelled = false;

		api.getSampleDataStatus( project.id )
			.then( ( result ) => {
				if ( ! cancelled ) {
					setSampleExists( result.exists );
				}
			} )
			.catch( () => {
				// Non-critical: the card still offers to generate content.
			} );

		return () => {
			cancelled = true;
		};
	}, [ project.id ] );

	useEffect( () => {
		let cancelled = false;

		getOnboardingStatus()
			.then( ( result ) => {
				if ( ! cancelled ) {
					setAnalyticsOptIn( result.analytics_opt_in );
					setDropoff( result.dropoff || {} );
				}
			} )
			.catch( () => {
				// Non-critical: the re-run control still works without drop-off bars.
			} );

		return () => {
			cancelled = true;
		};
	}, [] );

	useEffect( () => {
		let cancelled = false;

		api.listVersions()
			.then( ( result ) => {
				if ( ! cancelled ) {
					setVersions( result );
				}
			} )
			.catch( () => {
				// Non-critical: the default version stays as saved.
			} );

		api.getSettings()
			.then( ( result ) => {
				if ( ! cancelled ) {
					setSiteSettings( result );
					setDeleteDataOnUninstall( result.delete_data_on_uninstall );
					setShowPoweredBy( result.show_powered_by );
				}
			} )
			.catch( () => {
				// Non-critical: the checkbox just stays at its default (off).
			} );

		return () => {
			cancelled = true;
		};
	}, [] );

	useEffect( () => {
		if ( ! logoId ) {
			setLogoUrl( '' );
			return;
		}

		let cancelled = false;

		apiFetch< {
			source_url?: string;
			media_details?: { sizes?: { thumbnail?: { source_url?: string } } };
		} >( { path: `/wp/v2/media/${ logoId }` } )
			.then( ( media ) => {
				if ( ! cancelled ) {
					setLogoUrl(
						media.media_details?.sizes?.thumbnail?.source_url ||
							media.source_url ||
							''
					);
				}
			} )
			.catch( () => {
				if ( ! cancelled ) {
					setLogoUrl( '' );
				}
			} );

		return () => {
			cancelled = true;
		};
	}, [ logoId ] );

	const chooseLogo = () => {
		const frame = window.wp?.media?.( {
			title: __( 'Choose logo', 'itsmanzur-docs' ),
			button: { text: __( 'Use logo', 'itsmanzur-docs' ) },
			library: { type: 'image' },
			multiple: false,
		} );

		if ( ! frame ) {
			return;
		}

		frame.on( 'select', () => {
			const attachment = frame
				.state()
				.get( 'selection' )
				.first()
				.toJSON();
			setLogoId( attachment.id );
			setLogoUrl( attachment.sizes?.thumbnail?.url || attachment.url );
		} );
		frame.open();
	};

	const toggleDeleteDataOnUninstall = async ( checked: boolean ) => {
		setDeleteDataOnUninstall( checked );
		setDeleteDataSaving( true );
		try {
			await api.updateSettings( { delete_data_on_uninstall: checked } );
		} catch ( error ) {
			setDeleteDataOnUninstall( ! checked );
			setNotice( {
				status: 'error',
				message:
					error instanceof Error
						? error.message
						: __(
								'This setting could not be saved.',
								'itsmanzur-docs'
						  ),
			} );
		} finally {
			setDeleteDataSaving( false );
		}
	};

	const toggleShowPoweredBy = async ( checked: boolean ) => {
		setShowPoweredBy( checked );
		setShowPoweredBySaving( true );
		try {
			await api.updateSettings( { show_powered_by: checked } );
		} catch ( error ) {
			setShowPoweredBy( ! checked );
			setNotice( {
				status: 'error',
				message:
					error instanceof Error
						? error.message
						: __(
								'This setting could not be saved.',
								'itsmanzur-docs'
						  ),
			} );
		} finally {
			setShowPoweredBySaving( false );
		}
	};

	const generateSample = async () => {
		setSampleBusy( true );
		try {
			const result = await api.createSampleData( project.id );
			setSampleExists( true );
			setNotice( {
				status: 'success',
				message: sprintf(
					/* translators: 1: number of articles, 2: number of sections. */
					__(
						'Added %1$d sample articles across %2$d sections.',
						'itsmanzur-docs'
					),
					result.articles,
					result.sections
				),
			} );
		} catch ( error ) {
			setNotice( {
				status: 'error',
				message:
					error instanceof Error
						? error.message
						: __(
								'Sample content could not be created.',
								'itsmanzur-docs'
						  ),
			} );
		} finally {
			setSampleBusy( false );
		}
	};

	const removeSample = async () => {
		// eslint-disable-next-line no-alert
		const confirmed = window.confirm(
			__(
				'This permanently deletes the sample articles, including any edits you made to them. Continue?',
				'itsmanzur-docs'
			)
		);

		if ( ! confirmed ) {
			return;
		}

		setSampleBusy( true );
		try {
			const result = await api.removeSampleData( project.id );
			setSampleExists( false );
			setNotice( {
				status: 'success',
				message: sprintf(
					/* translators: %d: number of removed articles. */
					__( 'Removed %d sample articles.', 'itsmanzur-docs' ),
					result.articles
				),
			} );
		} catch ( error ) {
			setNotice( {
				status: 'error',
				message:
					error instanceof Error
						? error.message
						: __(
								'Sample content could not be removed.',
								'itsmanzur-docs'
						  ),
			} );
		} finally {
			setSampleBusy( false );
		}
	};

	const save = async () => {
		setSaving( true );
		try {
			const saved = await api.updateProject( project.id, {
				title: name,
				content: intro,
				status: published ? 'publish' : 'draft',
				meta: {
					_itsdz_kb_slug_base: slug || 'docs',
					_itsdz_kb_brand_color: color,
					_itsdz_kb_theme_mode: themeMode,
					_itsdz_kb_template: template,
					_itsdz_kb_layout_mode: layoutMode,
					_itsdz_kb_nav_style: navStyle,
					_itsdz_kb_logo: logoId,
					_itsdz_kb_show_toc: showToc ? '1' : '0',
					_itsdz_kb_show_feedback: showFeedback ? '1' : '0',
					_itsdz_kb_show_related: showRelated ? '1' : '0',
					_itsdz_kb_show_print: showPrint ? '1' : '0',
					_itsdz_kb_show_share: showShare ? '1' : '0',
					_itsdz_kb_access: access,
					_itsdz_kb_active_version: defaultVersion,
					_itsdz_kb_custom_css: customCss,
					_itsdz_kb_header_links: JSON.stringify(
						headerLinks.filter(
							( link ) => link.label.trim() && link.url.trim()
						)
					),
				},
			} );
			setProjects(
				projects.map( ( item ) =>
					item.id === saved.id ? saved : item
				)
			);
			setNotice( {
				status: 'success',
				message: __(
					'Documentation settings saved.',
					'itsmanzur-docs'
				),
			} );
		} catch ( error ) {
			setNotice( {
				status: 'error',
				message:
					error instanceof Error
						? error.message
						: __(
								'Settings could not be saved.',
								'itsmanzur-docs'
						  ),
			} );
		} finally {
			setSaving( false );
		}
	};

	const presetColors = [
		'#3858e9',
		'#0d9488',
		'#2563eb',
		'#7c3aed',
		'#db2777',
		'#ea580c',
		'#16a34a',
	];

	return (
		<div className="itsdz-settings-container">
			<div className="itsdz-settings-header">
				<div>
					<h1>
						{ __( 'Documentation Settings', 'itsmanzur-docs' ) }
					</h1>
					<p>
						{ __(
							'Customize identity, layout, colors, and global display preferences.',
							'itsmanzur-docs'
						) }
					</p>
				</div>
				<Button
					variant="primary"
					onClick={ () => void save() }
					disabled={ saving || ! name.trim() }
				>
					{ saving && <Spinner /> }{ ' ' }
					{ __( 'Save Settings', 'itsmanzur-docs' ) }
				</Button>
			</div>

			<div className="itsdz-settings-sections">
				{ /* Section 1: Project Identity & Permalinks */ }
				<Card className="itsdz-settings-card">
					<CardBody>
						<div className="itsdz-settings-card-header">
							<span
								className="dashicons dashicons-admin-generic"
								aria-hidden="true"
							/>
							<h2>
								{ __(
									'Identity & Permalinks',
									'itsmanzur-docs'
								) }
							</h2>
						</div>
						<div className="itsdz-form-grid-2">
							<TextControl
								label={ __( 'PROJECT NAME', 'itsmanzur-docs' ) }
								value={ name }
								onChange={ setName }
								placeholder={ __(
									'Documentation project title',
									'itsmanzur-docs'
								) }
							/>
							<div>
								<TextControl
									label={ __(
										'URL SLUG BASE',
										'itsmanzur-docs'
									) }
									value={ slug }
									onChange={ setSlug }
									placeholder={ __(
										'docs',
										'itsmanzur-docs'
									) }
								/>
								<div className="itsdz-setting-permalink-hint">
									<span>
										{ __( 'Base URL:', 'itsmanzur-docs' ) }{ ' ' }
										<code>
											{ window.location.origin }/
											{ slug || 'docs' }/
										</code>
									</span>
								</div>
							</div>
						</div>
						<TextareaControl
							label={ __( 'LANDING INTRO', 'itsmanzur-docs' ) }
							help={ __(
								'Shown under the title on the documentation homepage. Leave empty to use the default sentence.',
								'itsmanzur-docs'
							) }
							value={ intro }
							onChange={ setIntro }
							rows={ 3 }
						/>
					</CardBody>
				</Card>

				{ /* Section 2: Branding & Color Accent */ }
				<Card className="itsdz-settings-card">
					<CardBody>
						<div className="itsdz-settings-card-header">
							<span
								className="dashicons dashicons-art"
								aria-hidden="true"
							/>
							<h2>
								{ __(
									'Branding & Color Accent',
									'itsmanzur-docs'
								) }
							</h2>
						</div>
						<div className="itsdz-logo-picker">
							<span className="itsdz-field-label">
								{ __( 'DOCUMENTATION LOGO', 'itsmanzur-docs' ) }
							</span>
							<div className="itsdz-logo-picker-row">
								{ logoUrl ? (
									<img
										src={ logoUrl }
										alt=""
										className="itsdz-logo-preview"
									/>
								) : (
									<span className="itsdz-logo-placeholder">
										D
									</span>
								) }
								<Button
									variant="secondary"
									onClick={ chooseLogo }
								>
									{ logoId
										? __( 'Change logo', 'itsmanzur-docs' )
										: __(
												'Upload logo',
												'itsmanzur-docs'
										  ) }
								</Button>
								{ !! logoId && (
									<Button
										variant="tertiary"
										onClick={ () => {
											setLogoId( 0 );
											setLogoUrl( '' );
										} }
									>
										{ __( 'Remove', 'itsmanzur-docs' ) }
									</Button>
								) }
							</div>
						</div>
						<div className="itsdz-color-picker-box">
							<label
								className="itsdz-field-label"
								htmlFor="itsdz-settings-color-input"
							>
								{ __(
									'PRIMARY BRAND COLOR',
									'itsmanzur-docs'
								) }
							</label>
							<div className="itsdz-color-picker-controls">
								<input
									id="itsdz-settings-color-input"
									type="color"
									className="itsdz-color-swatch-input"
									value={ color }
									onChange={ ( event ) =>
										setColor( event.target.value )
									}
								/>
								<input
									type="text"
									className="itsdz-color-hex-input"
									value={ color }
									onChange={ ( event ) =>
										setColor( event.target.value )
									}
									placeholder="#3858e9"
								/>
								<div className="itsdz-color-presets">
									{ presetColors.map( ( hex ) => (
										<button
											key={ hex }
											type="button"
											className={ `itsdz-preset-btn ${
												color.toLowerCase() === hex
													? 'is-active'
													: ''
											}` }
											style={ { background: hex } }
											onClick={ () => setColor( hex ) }
											aria-label={ `Select color ${ hex }` }
										/>
									) ) }
								</div>
							</div>
						</div>
					</CardBody>
				</Card>

				{ /* Section 3: Visual Theme & Appearance */ }
				<Card className="itsdz-settings-card">
					<CardBody>
						<div className="itsdz-settings-card-header">
							<span
								className="dashicons dashicons-desktop"
								aria-hidden="true"
							/>
							<h2>
								{ __(
									'Appearance & Color Mode',
									'itsmanzur-docs'
								) }
							</h2>
						</div>
						<div className="itsdz-visual-choice-group">
							<span className="itsdz-field-label">
								{ __(
									'COLOR MODE PREFERENCE',
									'itsmanzur-docs'
								) }
							</span>
							<div className="itsdz-visual-grid-3">
								<button
									type="button"
									className={ `itsdz-choice-card ${
										themeMode === 'system'
											? 'is-selected'
											: ''
									}` }
									onClick={ () => setThemeMode( 'system' ) }
								>
									<span
										className="dashicons dashicons-admin-settings"
										aria-hidden="true"
									/>
									<strong>
										{ __(
											'System Auto',
											'itsmanzur-docs'
										) }
									</strong>
									<span>
										{ __(
											'Matches visitor’s OS setting',
											'itsmanzur-docs'
										) }
									</span>
								</button>
								<button
									type="button"
									className={ `itsdz-choice-card ${
										themeMode === 'light'
											? 'is-selected'
											: ''
									}` }
									onClick={ () => setThemeMode( 'light' ) }
								>
									<span
										className="dashicons dashicons-day"
										aria-hidden="true"
									/>
									<strong>
										{ __( 'Light Mode', 'itsmanzur-docs' ) }
									</strong>
									<span>
										{ __(
											'Always clean light theme',
											'itsmanzur-docs'
										) }
									</span>
								</button>
								<button
									type="button"
									className={ `itsdz-choice-card ${
										themeMode === 'dark'
											? 'is-selected'
											: ''
									}` }
									onClick={ () => setThemeMode( 'dark' ) }
								>
									<span
										className="dashicons dashicons-night"
										aria-hidden="true"
									/>
									<strong>
										{ __( 'Dark Mode', 'itsmanzur-docs' ) }
									</strong>
									<span>
										{ __(
											'Always sleek dark theme',
											'itsmanzur-docs'
										) }
									</span>
								</button>
							</div>
						</div>
					</CardBody>
				</Card>

				{ /* Section 4: Page Shell & Template Style */ }
				<Card className="itsdz-settings-card">
					<CardBody>
						<div className="itsdz-settings-card-header">
							<span
								className="dashicons dashicons-layout"
								aria-hidden="true"
							/>
							<h2>
								{ __(
									'Layout & Template Style',
									'itsmanzur-docs'
								) }
							</h2>
						</div>

						<div className="itsdz-visual-choice-group">
							<span className="itsdz-field-label">
								{ __( 'PAGE SHELL LAYOUT', 'itsmanzur-docs' ) }
							</span>
							<div className="itsdz-visual-grid-2">
								<button
									type="button"
									className={ `itsdz-choice-card ${
										layoutMode === 'canvas'
											? 'is-selected'
											: ''
									}` }
									onClick={ () => setLayoutMode( 'canvas' ) }
								>
									<span
										className="dashicons dashicons-welcome-view-site"
										aria-hidden="true"
									/>
									<strong>
										{ __(
											'Nirdeshio Canvas',
											'itsmanzur-docs'
										) }
									</strong>
									<span>
										{ __(
											'Standalone full-screen portal, zero theme conflicts',
											'itsmanzur-docs'
										) }
									</span>
								</button>
								<button
									type="button"
									className={ `itsdz-choice-card ${
										layoutMode === 'theme'
											? 'is-selected'
											: ''
									}` }
									onClick={ () => setLayoutMode( 'theme' ) }
								>
									<span
										className="dashicons dashicons-align-center"
										aria-hidden="true"
									/>
									<strong>
										{ __(
											'Active Theme Integration',
											'itsmanzur-docs'
										) }
									</strong>
									<span>
										{ __(
											'Integrates inside your active WordPress theme header & footer',
											'itsmanzur-docs'
										) }
									</span>
								</button>
							</div>
						</div>

						<div
							className="itsdz-visual-choice-group"
							style={ { marginTop: '22px' } }
						>
							<span className="itsdz-field-label">
								{ __( 'TEMPLATE STYLE', 'itsmanzur-docs' ) }
							</span>
							<div className="itsdz-visual-grid-3">
								<button
									type="button"
									className={ `itsdz-choice-card ${
										template === 'clean'
											? 'is-selected'
											: ''
									}` }
									onClick={ () => setTemplate( 'clean' ) }
								>
									<span
										className="dashicons dashicons-category"
										aria-hidden="true"
									/>
									<strong>
										{ __( 'Clean', 'itsmanzur-docs' ) }
									</strong>
									<span>
										{ __(
											'Minimalist, content-focused layout',
											'itsmanzur-docs'
										) }
									</span>
								</button>
								<button
									type="button"
									className={ `itsdz-choice-card ${
										template === 'modern'
											? 'is-selected'
											: ''
									}` }
									onClick={ () => setTemplate( 'modern' ) }
								>
									<span
										className="dashicons dashicons-superhero"
										aria-hidden="true"
									/>
									<strong>
										{ __( 'Modern', 'itsmanzur-docs' ) }
									</strong>
									<span>
										{ __(
											'Vibrant hero header & rich cards',
											'itsmanzur-docs'
										) }
									</span>
								</button>
								<button
									type="button"
									className={ `itsdz-choice-card ${
										template === 'compact'
											? 'is-selected'
											: ''
									}` }
									onClick={ () => setTemplate( 'compact' ) }
								>
									<span
										className="dashicons dashicons-excerpt-view"
										aria-hidden="true"
									/>
									<strong>
										{ __( 'Compact', 'itsmanzur-docs' ) }
									</strong>
									<span>
										{ __(
											'Dense sidebar layout for large docs',
											'itsmanzur-docs'
										) }
									</span>
								</button>
							</div>
						</div>

						<div
							className="itsdz-visual-choice-group"
							style={ { marginTop: '22px' } }
						>
							<span className="itsdz-field-label">
								{ __( 'LEFT NAVIGATION', 'itsmanzur-docs' ) }
							</span>
							<div className="itsdz-visual-grid-3">
								<button
									type="button"
									className={ `itsdz-choice-card ${
										navStyle === 'accordion'
											? 'is-selected'
											: ''
									}` }
									onClick={ () => setNavStyle( 'accordion' ) }
								>
									<span
										className="dashicons dashicons-list-view"
										aria-hidden="true"
									/>
									<strong>
										{ __( 'Accordion', 'itsmanzur-docs' ) }
									</strong>
									<span>
										{ __(
											'Collapsible sections with filled current page',
											'itsmanzur-docs'
										) }
									</span>
								</button>
								<button
									type="button"
									className={ `itsdz-choice-card ${
										navStyle === 'rail' ? 'is-selected' : ''
									}` }
									onClick={ () => setNavStyle( 'rail' ) }
								>
									<span
										className="dashicons dashicons-align-left"
										aria-hidden="true"
									/>
									<strong>
										{ __( 'Rail', 'itsmanzur-docs' ) }
									</strong>
									<span>
										{ __(
											'Narrower, denser sidebar for large docs',
											'itsmanzur-docs'
										) }
									</span>
								</button>
								<button
									type="button"
									className={ `itsdz-choice-card ${
										navStyle === 'tree' ? 'is-selected' : ''
									}` }
									onClick={ () => setNavStyle( 'tree' ) }
								>
									<span
										className="dashicons dashicons-networking"
										aria-hidden="true"
									/>
									<strong>
										{ __( 'Tree', 'itsmanzur-docs' ) }
									</strong>
									<span>
										{ __(
											'Nested sections in the public sidebar',
											'itsmanzur-docs'
										) }
									</span>
								</button>
							</div>
						</div>
					</CardBody>
				</Card>

				{ siteSettings && (
					<Card className="itsdz-settings-card">
						<CardBody>
							<div className="itsdz-settings-card-header">
								<span
									className="dashicons dashicons-lock"
									aria-hidden="true"
								/>
								<h2>{ __( 'Access', 'itsmanzur-docs' ) }</h2>
							</div>
							<CheckboxControl
								label={ __( 'Published', 'itsmanzur-docs' ) }
								help={ __(
									'Turn off to hide the whole project while you work on it.',
									'itsmanzur-docs'
								) }
								checked={ published }
								onChange={ setPublished }
							/>
							<AudienceField
								value={ access }
								roles={ siteSettings.reader_roles }
								onChange={ setAccess }
							/>
							{ siteSettings.can_manage_site && (
								<ManagerRoles
									settings={ siteSettings }
									onSaved={ setSiteSettings }
								/>
							) }
						</CardBody>
					</Card>
				) }

				{ siteSettings?.can_manage_site && (
					<Card className="itsdz-settings-card">
						<CardBody>
							<div className="itsdz-settings-card-header">
								<span
									className="dashicons dashicons-format-chat"
									aria-hidden="true"
								/>
								<h2>
									{ __( 'AI answers', 'itsmanzur-docs' ) }
								</h2>
							</div>
							<AiAnswers
								projectId={ project.id }
								settings={ siteSettings }
								onSaved={ setSiteSettings }
							/>
						</CardBody>
					</Card>
				) }

				<Card className="itsdz-settings-card">
					<CardBody>
						<div className="itsdz-settings-card-header">
							<span
								className="dashicons dashicons-visibility"
								aria-hidden="true"
							/>
							<h2>
								{ __( 'Article chrome', 'itsmanzur-docs' ) }
							</h2>
						</div>
						{ versions.length > 1 && (
							<SelectControl
								label={ __(
									'Default version',
									'itsmanzur-docs'
								) }
								help={ __(
									'Visitors can switch when published articles use two or more versions. Articles without a version appear in all of them.',
									'itsmanzur-docs'
								) }
								value={ String( defaultVersion ) }
								options={ [
									{
										label: __( 'Newest', 'itsmanzur-docs' ),
										value: '0',
									},
									...versions.map( ( version ) => ( {
										label: version.name,
										value: String( version.id ),
									} ) ),
								] }
								onChange={ ( value ) =>
									setDefaultVersion( Number( value ) )
								}
							/>
						) }
						<CheckboxControl
							label={ __(
								'Table of contents',
								'itsmanzur-docs'
							) }
							checked={ showToc }
							onChange={ setShowToc }
						/>
						<CheckboxControl
							label={ __(
								'Was this helpful? feedback',
								'itsmanzur-docs'
							) }
							checked={ showFeedback }
							onChange={ setShowFeedback }
						/>
						<CheckboxControl
							label={ __( 'Related articles', 'itsmanzur-docs' ) }
							checked={ showRelated }
							onChange={ setShowRelated }
						/>
						<CheckboxControl
							label={ __( 'Print button', 'itsmanzur-docs' ) }
							checked={ showPrint }
							onChange={ setShowPrint }
						/>
						<CheckboxControl
							label={ __( 'Share links', 'itsmanzur-docs' ) }
							checked={ showShare }
							onChange={ setShowShare }
						/>
					</CardBody>
				</Card>

				<Card className="itsdz-settings-card">
					<CardBody>
						<div className="itsdz-settings-card-header">
							<span
								className="dashicons dashicons-admin-links"
								aria-hidden="true"
							/>
							<h2>{ __( 'Header links', 'itsmanzur-docs' ) }</h2>
						</div>
						<p className="itsdz-settings-card-intro">
							{ __(
								'Optional shortcuts in the documentation header — Changelog, GitHub, Support, and similar.',
								'itsmanzur-docs'
							) }
						</p>
						{ headerLinks.map( ( link, index ) => (
							<div
								className="itsdz-header-link-row"
								key={ index }
							>
								<TextControl
									label={ __( 'Label', 'itsmanzur-docs' ) }
									value={ link.label }
									onChange={ ( value ) =>
										setHeaderLinks( ( current ) =>
											current.map( ( item, itemIndex ) =>
												itemIndex === index
													? { ...item, label: value }
													: item
											)
										)
									}
								/>
								<TextControl
									label={ __( 'URL', 'itsmanzur-docs' ) }
									value={ link.url }
									onChange={ ( value ) =>
										setHeaderLinks( ( current ) =>
											current.map( ( item, itemIndex ) =>
												itemIndex === index
													? { ...item, url: value }
													: item
											)
										)
									}
								/>
								<Button
									variant="tertiary"
									isDestructive
									onClick={ () =>
										setHeaderLinks( ( current ) =>
											current.filter(
												( _, itemIndex ) =>
													itemIndex !== index
											)
										)
									}
								>
									{ __( 'Remove', 'itsmanzur-docs' ) }
								</Button>
							</div>
						) ) }
						{ headerLinks.length < 4 && (
							<Button
								variant="secondary"
								onClick={ () =>
									setHeaderLinks( ( current ) => [
										...current,
										{ label: '', url: '' },
									] )
								}
							>
								{ __( 'Add link', 'itsmanzur-docs' ) }
							</Button>
						) }
					</CardBody>
				</Card>

				<Card className="itsdz-settings-card">
					<CardBody>
						<div className="itsdz-settings-card-header">
							<span
								className="dashicons dashicons-editor-code"
								aria-hidden="true"
							/>
							<h2>{ __( 'Custom CSS', 'itsmanzur-docs' ) }</h2>
						</div>
						<TextareaControl
							label={ __( 'Extra CSS', 'itsmanzur-docs' ) }
							help={ __(
								'Scoped yourself under .itsdz-docs. Executable CSS is stripped on save.',
								'itsmanzur-docs'
							) }
							value={ customCss }
							onChange={ setCustomCss }
							rows={ 8 }
						/>
					</CardBody>
				</Card>

				{ /* Section 5: Data & Privacy */ }
				<Card className="itsdz-settings-card">
					<CardBody>
						<div className="itsdz-settings-card-header">
							<span
								className="dashicons dashicons-privacy"
								aria-hidden="true"
							/>
							<h2>
								{ __( 'Data & Privacy', 'itsmanzur-docs' ) }
							</h2>
						</div>

						<CheckboxControl
							label={ __(
								'Delete all Nirdeshio data when the plugin is uninstalled',
								'itsmanzur-docs'
							) }
							help={ __(
								'Off by default. Removes your documentation projects, articles, and settings only when you actually delete the plugin — not on deactivation.',
								'itsmanzur-docs'
							) }
							checked={ deleteDataOnUninstall }
							disabled={
								deleteDataSaving ||
								! siteSettings?.can_manage_site
							}
							onChange={ ( checked: boolean ) =>
								void toggleDeleteDataOnUninstall( checked )
							}
						/>

						<CheckboxControl
							label={ __(
								'Show "Powered by Nirdeshio" credit',
								'itsmanzur-docs'
							) }
							help={ __(
								'Off by default. Adds a small attribution line to the bottom of your public documentation pages.',
								'itsmanzur-docs'
							) }
							checked={ showPoweredBy }
							disabled={ showPoweredBySaving }
							onChange={ ( checked: boolean ) =>
								void toggleShowPoweredBy( checked )
							}
						/>
					</CardBody>
				</Card>

				<Card className="itsdz-settings-card">
					<CardBody>
						<div className="itsdz-settings-card-header">
							<span
								className="dashicons dashicons-sos"
								aria-hidden="true"
							/>
							<h2>{ __( 'Setup wizard', 'itsmanzur-docs' ) }</h2>
						</div>
						<p className="itsdz-settings-card-intro">
							{ __(
								'Run the first-run wizard again. Your existing sections and articles are not deleted.',
								'itsmanzur-docs'
							) }
						</p>
						<Button
							variant="secondary"
							disabled={ wizardBusy }
							onClick={ () => {
								setWizardBusy( true );
								void onRerunWizard().finally( () =>
									setWizardBusy( false )
								);
							} }
						>
							{ wizardBusy && <Spinner /> }{ ' ' }
							{ __( 'Re-run setup wizard', 'itsmanzur-docs' ) }
						</Button>
						{ analyticsOptIn ? (
							<div className="itsdz-onboarding-dropoff">
								<p className="itsdz-settings-card-intro">
									{ __(
										'Anonymous setup drop-off on this site (step number and timestamp only).',
										'itsmanzur-docs'
									) }
								</p>
								{ [
									[ '0', __( 'Skipped', 'itsmanzur-docs' ) ],
									[ '1', __( 'Welcome', 'itsmanzur-docs' ) ],
									[ '2', __( 'Section', 'itsmanzur-docs' ) ],
									[
										'3',
										__( 'Navigation', 'itsmanzur-docs' ),
									],
									[
										'4',
										__( 'Shortcode', 'itsmanzur-docs' ),
									],
									[ '5', __( 'Complete', 'itsmanzur-docs' ) ],
								].map( ( [ key, label ] ) => {
									const count = Number( dropoff[ key ] || 0 );
									const max = Math.max(
										1,
										...Object.values( dropoff ).map(
											( value ) => Number( value || 0 )
										)
									);
									return (
										<div
											className="itsdz-onboarding-dropoff-row"
											key={ key }
										>
											<span>{ label }</span>
											<span
												className="itsdz-onboarding-dropoff-bar"
												style={ {
													width: `${ Math.round(
														( count / max ) * 100
													) }%`,
												} }
											/>
											<strong>{ count }</strong>
										</div>
									);
								} ) }
							</div>
						) : (
							<p className="itsdz-settings-card-intro">
								{ __(
									'Setup analytics stay off unless you opt in during the wizard. Nothing is sent off-site.',
									'itsmanzur-docs'
								) }
							</p>
						) }
					</CardBody>
				</Card>

				{ /* Section 6: Sample Content */ }
				<Card className="itsdz-settings-card">
					<CardBody>
						<div className="itsdz-settings-card-header">
							<span
								className="dashicons dashicons-welcome-add-page"
								aria-hidden="true"
							/>
							<h2>
								{ __( 'Sample Content', 'itsmanzur-docs' ) }
							</h2>
						</div>

						<p className="itsdz-settings-card-intro">
							{ sampleExists
								? __(
										'This project contains generated sample articles. Remove them once you have finished exploring — your own articles are never touched.',
										'itsmanzur-docs'
								  )
								: __(
										'Publishes eight ready-made articles across three sections so you can see a finished documentation site immediately. Every formatting feature is demonstrated, and you can delete it all in one click.',
										'itsmanzur-docs'
								  ) }
						</p>

						<div className="itsdz-sample-actions">
							<Button
								variant={
									sampleExists ? 'secondary' : 'primary'
								}
								onClick={ () => void generateSample() }
								disabled={ sampleBusy }
							>
								{ sampleBusy && <Spinner /> }{ ' ' }
								{ sampleExists
									? __(
											'Regenerate sample content',
											'itsmanzur-docs'
									  )
									: __(
											'Generate sample content',
											'itsmanzur-docs'
									  ) }
							</Button>
							{ sampleExists && (
								<Button
									variant="tertiary"
									isDestructive
									onClick={ () => void removeSample() }
									disabled={ sampleBusy }
								>
									{ __(
										'Remove sample content',
										'itsmanzur-docs'
									) }
								</Button>
							) }
						</div>
					</CardBody>
				</Card>

				<div className="itsdz-settings-footer-actions">
					<Button
						variant="primary"
						onClick={ () => void save() }
						disabled={ saving || ! name.trim() }
					>
						{ saving && <Spinner /> }{ ' ' }
						{ __( 'Save Settings', 'itsmanzur-docs' ) }
					</Button>
				</div>
			</div>
		</div>
	);
}
