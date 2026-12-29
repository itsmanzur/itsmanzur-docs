import { Button, SelectControl, Spinner } from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { api } from '../api';
import { store } from '../store';
import type { Project, Report, ReportArticle } from '../types';

const formatDay = ( day: string ) =>
	new Date( `${ day }T00:00:00` ).toLocaleDateString( undefined, {
		day: 'numeric',
		month: 'short',
	} );

const formatViews = ( day: string, views: number ) =>
	sprintf(
		/* translators: 1: date, 2: number of views. */
		_n( '%1$s: %2$d view', '%1$s: %2$d views', views, 'itsmanzur-docs' ),
		formatDay( day ),
		views
	);

function ArticleName( { article }: { article: ReportArticle } ) {
	return article.edit_url ? (
		<a href={ article.edit_url }>
			{ article.title || __( '(no title)', 'itsmanzur-docs' ) }
		</a>
	) : (
		<>{ article.title }</>
	);
}

function ViewsChart( { days }: { days: Report[ 'daily_views' ] } ) {
	const [ active, setActive ] = useState< number | null >( null );
	const peak = Math.max( 1, ...days.map( ( day ) => day.views ) );
	const shown = null === active ? null : days[ active ];

	return (
		<figure className="itsdz-views-chart">
			<figcaption aria-hidden="true">
				{ shown
					? formatViews( shown.day, shown.views )
					: sprintf(
							/* translators: %d: highest number of views in one day. */
							__( 'Busiest day: %d views', 'itsmanzur-docs' ),
							Math.max( 0, ...days.map( ( day ) => day.views ) )
					  ) }
			</figcaption>
			<div
				className="itsdz-views-bars"
				aria-hidden="true"
				onMouseLeave={ () => setActive( null ) }
			>
				{ days.map( ( day, index ) => (
					<span
						key={ day.day }
						className={ index === active ? 'is-active' : '' }
						onMouseEnter={ () => setActive( index ) }
					>
						<i
							style={ {
								height: `${ ( day.views / peak ) * 100 }%`,
							} }
						/>
					</span>
				) ) }
			</div>
			<div className="itsdz-views-axis" aria-hidden="true">
				<span>{ formatDay( days[ 0 ].day ) }</span>
				<span>{ formatDay( days[ days.length - 1 ].day ) }</span>
			</div>
			<ul className="screen-reader-text">
				{ days
					.filter( ( day ) => day.views )
					.map( ( day ) => (
						<li key={ day.day }>
							{ formatViews( day.day, day.views ) }
						</li>
					) ) }
			</ul>
		</figure>
	);
}

interface TableProps {
	title: string;
	intro?: string;
	empty: string;
	columns: string[];
	rows: { key: string | number; cells: ReactNode[] }[];
}

function ReportTable( { title, intro, empty, columns, rows }: TableProps ) {
	return (
		<section className="itsdz-report-card">
			<h2>{ title }</h2>
			{ intro && <p>{ intro }</p> }
			{ rows.length ? (
				<table>
					<thead>
						<tr>
							{ columns.map( ( column ) => (
								<th key={ column } scope="col">
									{ column }
								</th>
							) ) }
						</tr>
					</thead>
					<tbody>
						{ rows.map( ( row ) => (
							<tr key={ row.key }>
								{ row.cells.map( ( cell, index ) => (
									<td key={ columns[ index ] }>{ cell }</td>
								) ) }
							</tr>
						) ) }
					</tbody>
				</table>
			) : (
				<p className="itsdz-report-empty">{ empty }</p>
			) }
		</section>
	);
}

export function Reports( { project }: { project: Project } ) {
	const [ days, setDays ] = useState( 30 );
	const [ report, setReport ] = useState< Report | null >( null );
	const { setNotice } = useDispatch( store );

	useEffect( () => {
		let current = true;
		setReport( null );
		api.getReport( project.id, days )
			.then( ( result ) => current && setReport( result ) )
			.catch( ( error: Error ) => {
				if ( current ) {
					void setNotice( {
						status: 'error',
						message: error.message,
					} );
				}
			} );
		return () => {
			current = false;
		};
	}, [ project.id, days, setNotice ] );

	const removeComment = async ( id: number ) => {
		if (
			// eslint-disable-next-line no-alert
			! window.confirm(
				__(
					'Delete this feedback? Its vote is removed too.',
					'itsmanzur-docs'
				)
			)
		) {
			return;
		}
		try {
			await api.deleteFeedback( id );
			setReport( await api.getReport( project.id, days ) );
		} catch ( error ) {
			setNotice( {
				status: 'error',
				message: ( error as Error ).message,
			} );
		}
	};

	const totalViews = report
		? report.daily_views.reduce( ( sum, day ) => sum + day.views, 0 )
		: 0;
	const votes = report
		? report.feedback.helpful + report.feedback.not_helpful
		: 0;
	const searchRows = ( searches: Report[ 'searches' ][ 'popular' ] ) =>
		searches.map( ( search ) => ( {
			key: search.query,
			cells: [ search.query, search.count, search.clicks ],
		} ) );

	return (
		<div className="itsdz-settings-container itsdz-reports">
			<div className="itsdz-settings-header">
				<div>
					<h1>{ __( 'Reports', 'itsmanzur-docs' ) }</h1>
					<p>
						{ __(
							'What visitors read, search for, and tell you. Your own visits are not counted, and nothing leaves this site.',
							'itsmanzur-docs'
						) }
					</p>
				</div>
				<SelectControl
					label={ __( 'Period', 'itsmanzur-docs' ) }
					value={ String( days ) }
					options={ [ 7, 30, 90, 365 ].map( ( value ) => ( {
						label: sprintf(
							/* translators: %d: number of days. */
							__( 'Last %d days', 'itsmanzur-docs' ),
							value
						),
						value: String( value ),
					} ) ) }
					onChange={ ( value ) => setDays( Number( value ) ) }
				/>
			</div>

			{ ! report ? (
				<Spinner />
			) : (
				<>
					<dl className="itsdz-report-stats">
						<div>
							<dt>{ __( 'Views', 'itsmanzur-docs' ) }</dt>
							<dd>{ totalViews.toLocaleString() }</dd>
						</div>
						<div>
							<dt>
								{ __( 'Found it helpful', 'itsmanzur-docs' ) }
							</dt>
							<dd>
								{ votes
									? `${ Math.round(
											( report.feedback.helpful /
												votes ) *
												100
									  ) }%`
									: '—' }
								<small>
									{ sprintf(
										/* translators: %d: number of votes. */
										_n(
											'%d vote',
											'%d votes',
											votes,
											'itsmanzur-docs'
										),
										votes
									) }
								</small>
							</dd>
						</div>
						<div>
							<dt>{ __( 'Searches', 'itsmanzur-docs' ) }</dt>
							<dd>
								{ report.searches.total.toLocaleString() }
								<small>
									{ sprintf(
										/* translators: %d: number of searches. */
										__(
											'%d found nothing',
											'itsmanzur-docs'
										),
										report.searches.empty_total
									) }
								</small>
							</dd>
						</div>
					</dl>

					<section className="itsdz-report-card">
						<h2>{ __( 'Views per day', 'itsmanzur-docs' ) }</h2>
						<ViewsChart days={ report.daily_views } />
					</section>

					<div className="itsdz-report-grid">
						<ReportTable
							title={ __(
								'Searches that found nothing',
								'itsmanzur-docs'
							) }
							intro={ __(
								'Good ideas for your next article.',
								'itsmanzur-docs'
							) }
							empty={ __(
								'Every search found something.',
								'itsmanzur-docs'
							) }
							columns={ [
								__( 'Search', 'itsmanzur-docs' ),
								__( 'Times', 'itsmanzur-docs' ),
							] }
							rows={ report.searches.no_results.map(
								( search ) => ( {
									key: search.query,
									cells: [ search.query, search.count ],
								} )
							) }
						/>
						<ReportTable
							title={ __( 'Popular searches', 'itsmanzur-docs' ) }
							empty={ __( 'No searches yet.', 'itsmanzur-docs' ) }
							columns={ [
								__( 'Search', 'itsmanzur-docs' ),
								__( 'Times', 'itsmanzur-docs' ),
								__( 'Opened a result', 'itsmanzur-docs' ),
							] }
							rows={ searchRows( report.searches.popular ) }
						/>
						<ReportTable
							title={ __(
								'Most read articles',
								'itsmanzur-docs'
							) }
							empty={ __( 'No views yet.', 'itsmanzur-docs' ) }
							columns={ [
								__( 'Article', 'itsmanzur-docs' ),
								__( 'Views', 'itsmanzur-docs' ),
							] }
							rows={ report.top_articles.map( ( article ) => ( {
								key: article.id,
								cells: [
									<ArticleName
										key="name"
										article={ article }
									/>,
									article.views,
								],
							} ) ) }
						/>
						<ReportTable
							title={ __(
								'Articles that need work',
								'itsmanzur-docs'
							) }
							empty={ __(
								'Nobody has marked an article as unhelpful.',
								'itsmanzur-docs'
							) }
							columns={ [
								__( 'Article', 'itsmanzur-docs' ),
								__( 'Not helpful', 'itsmanzur-docs' ),
								__( 'Helpful', 'itsmanzur-docs' ),
							] }
							rows={ report.feedback.articles.map(
								( article ) => ( {
									key: article.id,
									cells: [
										<ArticleName
											key="name"
											article={ article }
										/>,
										article.not_helpful,
										article.helpful,
									],
								} )
							) }
						/>
					</div>

					<section className="itsdz-report-card">
						<h2>{ __( 'Visitor comments', 'itsmanzur-docs' ) }</h2>
						{ report.feedback.comments.length ? (
							<ul className="itsdz-report-comments">
								{ report.feedback.comments.map( ( item ) => (
									<li key={ item.feedback_id }>
										<blockquote>
											{ item.comment }
										</blockquote>
										<footer>
											<ArticleName article={ item } />
											<time dateTime={ item.created_at }>
												{ new Date(
													item.created_at
												).toLocaleDateString() }
											</time>
											<Button
												variant="link"
												isDestructive
												onClick={ () =>
													void removeComment(
														item.feedback_id
													)
												}
											>
												{ __(
													'Delete',
													'itsmanzur-docs'
												) }
											</Button>
										</footer>
									</li>
								) ) }
							</ul>
						) : (
							<p className="itsdz-report-empty">
								{ __( 'No comments yet.', 'itsmanzur-docs' ) }
							</p>
						) }
					</section>
				</>
			) }
		</div>
	);
}
