/**
 * Shared Topical Authority Panel Component
 *
 * This component is used by both Gutenberg and Elementor editors.
 *
 * @package Converseo
 */

import { useState, useEffect, useCallback } from '@wordpress/element';
import { Icon } from '@wordpress/components';
import { starFilled, chevronDown, chevronUp, lock } from '@wordpress/icons';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

/**
 * Locked State Component - Shows when API is not configured.
 *
 * @param {Object} props Component props.
 * @param {string} props.settingsUrl URL to settings page.
 */
export const LockedState = ({ settingsUrl }) => {
	return (
		<div className="topical-authority-panel">
			<div className="ta-card ta-locked-state">
				<div className="ta-locked-icon-wrapper">
					<div className="ta-locked-icon">
						<Icon icon={ lock } size={ 32 } />
					</div>
				</div>

				<div className="ta-locked-title">
					{ __( 'API Configuration Required', 'converseo' ) }
				</div>

				<div className="ta-locked-description">
					{ __(
						'To generate topical authority suggestions, please connect Converseo with your API credentials.',
						'converseo'
					) }
				</div>

				<a
					href={ settingsUrl }
					className="ta-button ta-settings-link"
					target="_blank"
					rel="noopener noreferrer"
				>
					<span className="dashicons dashicons-admin-generic"></span>
					<span>{ __( 'Open Settings', 'converseo' ) }</span>
				</a>

				<div className="ta-locked-footer">
					{ __( 'Once configured, you can start generating AI-powered topic suggestions instantly.', 'converseo' ) }
				</div>
			</div>
		</div>
	);
};

/**
 * Usage Metric Component - Shows remaining API requests in a compact inline style.
 *
 * @param {Object} props Component props.
 * @param {Object} props.usage Usage data object.
 * @param {boolean} props.loading Whether data is loading.
 */
export const UsageMetric = ({ usage, loading = false }) => {
	if ( ! usage && ! loading ) {
		return null;
	}

	const { limit = 0, remaining = 0, used = 0 } = usage || {};
	const percent = limit > 0 ? ( remaining / limit ) * 100 : 0;

	let statusClass = '';
	let statusText = '';
	if ( percent < 20 ) {
		statusClass = 'danger';
		statusText = __( 'Low', 'converseo' );
	} else if ( percent < 50 ) {
		statusClass = 'warning';
		statusText = __( 'Medium', 'converseo' );
	} else {
		statusClass = 'success';
		statusText = __( 'Good', 'converseo' );
	}

	return (
		<div className="ta-usage-metric">
			<div className="ta-usage-metric-header">
				<span className="ta-usage-metric-icon">
					<span className="dashicons dashicons-chart-bar"></span>
				</span>
				<span className="ta-usage-metric-title">{ __( 'API Usage', 'converseo' ) }</span>
				{ loading && <span className="dashicons dashicons-update ta-usage-loading"></span> }
			</div>
			{ usage && (
				<>
					<div className="ta-usage-metric-stats">
						<div className="ta-usage-metric-stat">
							<span className="ta-usage-metric-value ta-remaining">{ remaining }</span>
							<span className="ta-usage-metric-label">{ __( 'Remaining', 'converseo' ) }</span>
						</div>
						<div className="ta-usage-metric-divider"></div>
						<div className="ta-usage-metric-stat">
							<span className="ta-usage-metric-value ta-used">{ used }</span>
							<span className="ta-usage-metric-label">{ __( 'Used', 'converseo' ) }</span>
						</div>
						<div className="ta-usage-metric-divider"></div>
						<div className="ta-usage-metric-stat">
							<span className="ta-usage-metric-value">{ limit }</span>
							<span className="ta-usage-metric-label">{ __( 'Limit', 'converseo' ) }</span>
						</div>
					</div>
					<div className="ta-usage-metric-progress">
						<div
							className={ `ta-usage-metric-progress-fill ${ statusClass }` }
							style={{ width: `${ percent }%` }}
						></div>
					</div>
					<div className={ `ta-usage-metric-status ${ statusClass }` }>
						{ statusText }
					</div>
				</>
			) }
		</div>
	);
};

/**
 * Loading Skeleton Component
 */
export const LoadingSkeleton = () => {
	return (
		<div className="loading-wrapper">
			{ [1, 2, 3, 4, 5].map((i) => (
				<div key={i} className="loading-card">
					<div className="loading-line short"></div>
					<div className="loading-line long"></div>
					<div className="loading-line medium"></div>
				</div>
			)) }
		</div>
	);
};

/**
 * Suggestion Card Component
 *
 * @param {Object} props Component props.
 * @param {Object} props.suggestion Suggestion data.
 * @param {boolean} props.isExpanded Whether the card is expanded.
 * @param {Function} props.onToggle Toggle callback.
 */
export const SuggestionCard = ({ suggestion, isExpanded, onToggle }) => {
	return (
		<div className="suggestion-card">
			<div className="topic-header" onClick={ onToggle }>
				<div style={{ flex: 1 }}>
					<div className="topic-title">
						{ suggestion.topic }
					</div>
					{ ! isExpanded && suggestion.description && (
						<div className="topic-description">
							{ suggestion.description }
						</div>
					) }
				</div>
				<button
					className="expand-button"
					onClick={ ( e ) => {
						e.stopPropagation();
						onToggle();
					}}
					aria-label={ isExpanded ? __( 'Collapse', 'converseo' ) : __( 'Expand', 'converseo' ) }
				>
					<Icon icon={ isExpanded ? chevronUp : chevronDown } size={ 20 } />
				</button>
			</div>

			{ isExpanded && (
				<div className="expanded-content">
					{ suggestion.description && (
						<div className="topic-description" style={{ marginTop: 0 }}>
							{ suggestion.description }
						</div>
					) }
					{ suggestion.talking_points && suggestion.talking_points.length > 0 && (
						<div className="talking-points-section">
							<div className="talking-points-title">
								{ __( 'Key Talking Points', 'converseo' ) }
							</div>
							<ul className="talking-points-list">
								{ suggestion.talking_points.map((point, idx) => (
									<li key={ idx }>{ point }</li>
								)) }
							</ul>
						</div>
					) }
				</div>
			) }
		</div>
	);
};

/**
 * Suggestions List Component
 *
 * @param {Object} props Component props.
 * @param {Array} props.suggestions Array of suggestions.
 * @param {Array} props.expandedTopics Array of expanded topic indices.
 * @param {Function} props.onToggle Toggle callback.
 */
export const SuggestionsList = ({ suggestions, expandedTopics, onToggle }) => {
	if ( ! suggestions || suggestions.length === 0 ) {
		return null;
	}

	return (
		<>
			<div className="section-header">
				{ __( 'Suggested Topics', 'converseo' ) }
				<span className="count-badge">{ suggestions.length }</span>
			</div>

			{ suggestions.map( ( suggestion, index ) => (
				<SuggestionCard
					key={ index }
					suggestion={ suggestion }
					isExpanded={ expandedTopics.includes( index ) }
					onToggle={ () => onToggle( index ) }
				/>
			)) }
		</>
	);
};

/**
 * Out-of-quota banner when remaining hits zero.
 */
const QuotaLocked = ({ resetDate }) => (
	<div className="ta-locked-inline">
		<div className="ta-locked-inline-text">
			{ __( 'No requests left. Please wait for your quota to renew. ', 'converseo' ) }

			{ resetDate && (
				<span className="ta-locked-inline-reset">{ resetDate }</span>
			) }
		</div>
	</div>
);

/**
 * Main Topical Authority Panel Component
 *
 * @param {Object} props Component props.
 * @param {string} props.postTitle Current post title.
 * @param {string} props.apiPath API path for suggestions.
 * @param {string} props.usagePath API path for usage.
 * @param {boolean} props.isConfigured Whether API is configured.
 * @param {string} props.settingsUrl URL to settings page.
 */
export const TopicalAuthorityPanel = ({
	postTitle,
	apiPath,
	usagePath,
	isConfigured,
	settingsUrl
}) => {
	const [ suggestions, setSuggestions ] = useState( [] );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ expandedTopics, setExpandedTopics ] = useState( [] );
	const [ usage, setUsage ] = useState( null );
	const [ usageLoading, setUsageLoading ] = useState( false );

	const isOutOfQuota = usage && usage.remaining === 0;
	const resetLabel = usage?.reset_date
		? new Date( usage.reset_date ).toLocaleString()
		: '';

	// Fetch usage on mount if configured.
	useEffect( () => {
		if ( isConfigured && usagePath ) {
			fetchUsage();
		}
	}, [ isConfigured, usagePath ] );

	// Fetch usage data.
	const fetchUsage = useCallback( async () => {
		if ( ! usagePath ) {
			return;
		}

		setUsageLoading( true );

		try {
			const response = await apiFetch({
				path: usagePath,
				method: 'GET',
			});

			if ( response.usage ) {
				setUsage( response.usage );
			}
		} catch ( err ) {
			// Silently fail for usage - it's not critical.
			console.warn( 'Failed to fetch usage:', err.message );
		} finally {
			setUsageLoading( false );
		}
	}, [ usagePath ] );

	// Toggle topic expansion
	const toggleExpand = useCallback( ( index ) => {
		setExpandedTopics( prev =>
			prev.includes( index )
				? prev.filter( i => i !== index )
				: [ ...prev, index ]
		);
	}, [] );

	// Fetch suggestions from backend.
	const fetchSuggestions = useCallback( async () => {
		if ( ! postTitle || postTitle.trim() === '' ) {
			setError( __( 'Please enter a post title first.', 'converseo' ) );
			return;
		}

		if ( ! apiPath ) {
			setError( __( 'Plugin configuration error. Please refresh the page.', 'converseo' ) );
			return;
		}

		// Check usage limit.
		if ( usage && usage.remaining === 0 ) {
			setError( __( 'You have reached your API request limit. Please wait for it to reset.', 'converseo' ) );
			return;
		}

		setLoading( true );
		setError( null );
		setUsageLoading( true );

		try {
			const response = await apiFetch({
				path: apiPath,
				method: 'POST',
				data: {
					post_title: postTitle,
				},
			});

			setSuggestions( response.suggestions || [] );
			setExpandedTopics( [] );

			if ( response.usage ) {
				setUsage( response.usage );
			} else {
				await fetchUsage();
			}
		} catch ( err ) {
			setError( err.message || __( 'Failed to fetch suggestions. Please try again.', 'converseo' ) );
			setSuggestions( [] );
		} finally {
			setLoading( false );
			setUsageLoading( false );
		}
	}, [ postTitle, apiPath, usage, fetchUsage ] );

	// If not configured, show locked state.
	if ( ! isConfigured ) {
		return <LockedState settingsUrl={ settingsUrl } />;
	}

	const shouldDisableButton = loading || ! postTitle || ! apiPath || isOutOfQuota;

	return (
		<div className="topical-authority-panel">
			<div className="ta-card">
				<div className="ta-description">
					{ __( 'Get AI-powered topical authority suggestions for comprehensive content', 'converseo' ) }
				</div>

				<button
					className="ta-button"
					onClick={ fetchSuggestions }
					disabled={ shouldDisableButton }
				>
					{ loading ? (
						<>
							<span className="dashicons dashicons-update" style={{ animation: 'rotation 1s infinite linear' }}></span>
							<span>{ __( 'Analyzing...', 'converseo' ) }</span>
						</>
					) : (
						<>
							<Icon icon={ starFilled } />
							<span>{ __( 'Generate Suggestions', 'converseo' ) }</span>
						</>
					) }
				</button>

				<UsageMetric usage={ usage } loading={ usageLoading } />

				{ isOutOfQuota && (
					<div className="ta-notice is-warning" style={{ marginTop: '12px' }}>
						<QuotaLocked resetDate={ resetLabel } />
					</div>
				) }
			</div>

			{ error && (
				<div className="ta-notice is-error">
					{ error }
				</div>
			) }

			{ loading && <LoadingSkeleton /> }

			{ ! loading && (
				<SuggestionsList
					suggestions={ suggestions }
					expandedTopics={ expandedTopics }
					onToggle={ toggleExpand }
				/>
			) }
		</div>
	);
};

export default TopicalAuthorityPanel;
