import React, { Component, Suspense } from 'react';
import PropTypes from 'prop-types';
import { __, _n, sprintf } from '@wordpress/i18n';
import { bindActionCreators } from 'redux';
import { connect } from 'react-redux';

import * as apiActions from '../actions/apiActions';
import * as configActions from '../actions/configActions';
import * as eventsActions from '../actions/eventsActions';
import Entries from '../components/Entries';
import PaginationContainer, {
	isLoadMore,
} from '../containers/PaginationContainer';
import EventsContainer from '../containers/EventsContainer';
import UpdateButton from '../components/UpdateButton';
import Editor from '../components/Editor';

class AppContainer extends Component {
	constructor() {
		super();
		this.eventsContainer = document.getElementById( 'liveblog-key-events' );
	}

	componentDidMount() {
		const { loadConfig, getEntries, getEvents, startPolling } = this.props;
		loadConfig( window.liveblog_settings );
		getEntries( 1, window.location.hash );
		// Don't poll if the liveblog is archived - there won't be new entries
		if ( window.liveblog_settings.state !== 'archive' ) {
			startPolling();
		}
		if ( this.eventsContainer ) {
			getEvents();
		}
	}

	render() {
		const { page, loading, entries, polling, mergePolling, config, total } =
			this.props;
		const canEdit = config.is_liveblog_editable === '1';
		const loadMore = isLoadMore( config.pagination_type, page );

		return (
			<div style={ { position: 'relative' } }>
				{ page === 1 && canEdit && (
					<Suspense
						fallback={
							<div>{ __( 'Loading editor…', 'liveblog' ) }</div>
						}
					>
						<Editor isEditing={ false } />
					</Suspense>
				) }
				<UpdateButton
					polling={ polling }
					click={ () => mergePolling() }
				/>
				{ canEdit && (
					<div className="liveblog-updates-count">
						{ sprintf(
							/* translators: %d: number of entries in the liveblog */
							_n( '%d entry', '%d entries', total, 'liveblog' ),
							total
						) }
					</div>
				) }
				{ ! loadMore && <PaginationContainer /> }
				<Entries loading={ loading } entries={ entries } />
				<PaginationContainer />
				{ this.eventsContainer && (
					<EventsContainer
						container={ this.eventsContainer }
						title={ this.eventsContainer.getAttribute(
							'data-title'
						) }
					/>
				) }
			</div>
		);
	}
}

AppContainer.propTypes = {
	loadConfig: PropTypes.func,
	getEntries: PropTypes.func,
	getEvents: PropTypes.func,
	startPolling: PropTypes.func,
	api: PropTypes.object,
	entries: PropTypes.array,
	page: PropTypes.number,
	loading: PropTypes.bool,
	polling: PropTypes.array,
	mergePolling: PropTypes.func,
	config: PropTypes.object,
	total: PropTypes.number,
};

const mapStateToProps = ( state ) => {
	const entries = Object.keys( state.api.entries ).map(
		( key ) => state.api.entries[ key ]
	);

	return {
		page: state.pagination.page,
		loading: state.api.loading,
		entries: isLoadMore(
			state.config.pagination_type,
			state.pagination.page
		)
			? entries
			: entries.slice( 0, state.config.entries_per_page ),
		polling: Object.keys( state.polling.entries ),
		config: state.config,
		total: state.pagination.total,
	};
};

const mapDispatchToProps = ( dispatch ) =>
	bindActionCreators(
		{
			...configActions,
			...apiActions,
			...eventsActions,
		},
		dispatch
	);

export default connect( mapStateToProps, mapDispatchToProps )( AppContainer );
