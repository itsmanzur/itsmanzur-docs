export interface ProjectMeta {
	_itsdz_kb_logo: number;
	_itsdz_kb_brand_color: string;
	_itsdz_kb_theme_mode: 'light' | 'dark' | 'system';
	_itsdz_kb_template: 'clean' | 'modern' | 'compact';
	_itsdz_kb_doc_type: string;
	_itsdz_kb_slug_base: string;
	_itsdz_kb_layout_mode: 'canvas' | 'theme';
	_itsdz_kb_nav_style: 'accordion' | 'rail' | 'line' | 'tree';
	_itsdz_kb_show_toc: '0' | '1';
	_itsdz_kb_show_feedback: '0' | '1';
	_itsdz_kb_show_related: '0' | '1';
	_itsdz_kb_show_print: '0' | '1';
	_itsdz_kb_show_share: '0' | '1';
	/** `public`, `members`, or `roles:` followed by role slugs. */
	_itsdz_kb_access: string;
	_itsdz_kb_custom_css: string;
	_itsdz_kb_header_links: string;
	_itsdz_kb_active_version: number;
}

export interface Project {
	id: number;
	title: string;
	content: string;
	slug: string;
	status: 'draft' | 'publish';
	url: string;
	meta: ProjectMeta;
}

export interface Article {
	id: number;
	kb_id: number;
	title: string;
	content: string;
	slug: string;
	status: 'draft' | 'publish';
	menu_order: number;
	reading_time: number;
	/** ISO date (YYYY-MM-DD) the article was last reviewed, or '' when never. */
	last_reviewed: string;
	/** RFC3339 timestamp of the last content edit. */
	modified: string;
	section_ids: number[];
	tag_ids: number[];
	version_id: number;
	url: string;
}

export interface Section {
	id: number;
	name: string;
	parent: number;
	count: number;
	description?: string;
	meta?: {
		_itsdz_section_icon?: string;
		_itsdz_section_order?: number;
	};
}

export interface ReportArticle {
	id: number;
	title: string;
	/** Empty when the article no longer exists. */
	edit_url: string;
}

interface ReportSearch {
	query: string;
	count: number;
	results: number;
	clicks: number;
}

export interface Report {
	from: string;
	daily_views: { day: string; views: number }[];
	top_articles: ( ReportArticle & { views: number } )[];
	feedback: {
		helpful: number;
		not_helpful: number;
		articles: ( ReportArticle & {
			helpful: number;
			not_helpful: number;
		} )[];
		comments: ( ReportArticle & {
			feedback_id: number;
			helpful: boolean;
			comment: string;
			created_at: string;
		} )[];
	};
	searches: {
		total: number;
		empty_total: number;
		popular: ReportSearch[];
		no_results: ReportSearch[];
	};
}

export interface SiteSettings {
	delete_data_on_uninstall: boolean;
	show_powered_by: boolean;
	/** Whether the current user may change site-wide permissions. */
	can_manage_site: boolean;
	manager_roles: {
		slug: string;
		name: string;
		can_manage: boolean;
		locked: boolean;
	}[];
	/** Role names by slug. */
	reader_roles: Record< string, string >;
	ai: {
		/** Whether this WordPress version has an AI client. */
		supported: boolean;
		/** Whether a provider that can write text is connected. */
		ready: boolean;
		connectors_url: string;
		/** Project IDs with AI answers turned on. */
		projects: number[];
		daily_limit: number;
		used_today: number;
		model: string;
		last_error: string;
	};
}

export interface MigrationStatus {
	/** Plugin the content comes from, or an empty string. */
	source: string;
	total: number;
	remaining: number;
}

export interface HeaderLink {
	label: string;
	url: string;
}

export interface AdminConfiguration {
	pluginUrl: string;
	pluginVersion: string;
	restNonce: string;
	restRoot: string;
	siteName: string;
	user: {
		displayName: string;
		id: number;
	};
}

interface WpMediaAttachment {
	id: number;
	url: string;
	sizes?: {
		thumbnail?: { url: string };
	};
}

interface WpMediaFrame {
	on: ( event: 'select', callback: () => void ) => void;
	open: () => void;
	state: () => {
		get: ( key: 'selection' ) => {
			first: () => { toJSON: () => WpMediaAttachment };
		};
	};
}

declare global {
	interface Window {
		itsdzAdmin: AdminConfiguration;
		wp?: {
			media: ( args: Record< string, unknown > ) => WpMediaFrame;
		};
	}
}
