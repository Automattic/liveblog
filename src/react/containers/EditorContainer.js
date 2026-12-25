import React, { Component } from 'react';
import PropTypes from 'prop-types';
import { bindActionCreators } from 'redux';
import { connect } from 'react-redux';
import { __, _n, _x, isRTL, sprintf } from '@wordpress/i18n';
import { components } from 'react-select';
import { AsyncPaginate as Async } from 'react-select-async-paginate';
import { html } from 'js-beautify';
import { timeout, map } from 'rxjs/operators';

import * as apiActions from '../actions/apiActions';
import * as userActions from '../actions/userActions';

import { getAuthors, getHashtags, uploadImage } from '../services/api';

import PreviewContainer from './PreviewContainer';
import AuthorSelectOption from '../components/AuthorSelectOption';
import HTMLInput from '../components/HTMLInput';

import { getImageSize } from '../utils/utils';

// Lazy load LexicalEditor for code splitting
const LexicalEditor = React.lazy( () => import( '../Editor/LexicalEditor' ) );

/**
 * Translated versions of react-select's screen reader messages, which are
 * English only. Mirrors its defaults for a searchable multi-select.
 */
const ariaLiveMessages = {
	guidance: ( { context, tabSelectsValue, isInitialFocus, ...props } ) => {
		switch ( context ) {
			case 'menu':
				return tabSelectsValue
					? __(
							'Use Up and Down to choose options, press Enter to select the currently focused option, press Escape to exit the menu, press Tab to select the option and exit the menu.',
							'liveblog'
						)
					: __(
							'Use Up and Down to choose options, press Enter to select the currently focused option, press Escape to exit the menu.',
							'liveblog'
						);
			case 'input':
				return isInitialFocus
					? sprintf(
							/* translators: %s: name of the field */
							__(
								'%s is focused, type to refine list, press Down to open the menu, press Left to focus selected values.',
								'liveblog'
							),
							props[ 'aria-label' ]
						)
					: '';
			case 'value':
				return __(
					'Use Left and Right to toggle between focused values, press Backspace to remove the currently focused value.',
					'liveblog'
				);
			default:
				return '';
		}
	},
	onChange: ( { action, label = '', labels, isDisabled } ) => {
		switch ( action ) {
			case 'deselect-option':
			case 'pop-value':
			case 'remove-value':
				/* translators: %s: author name */
				return sprintf( __( '%s, deselected.', 'liveblog' ), label );
			case 'clear':
				return __(
					'All selected options have been cleared.',
					'liveblog'
				);
			case 'select-option':
			case 'initial-input-focus':
				if ( isDisabled ) {
					return sprintf(
						/* translators: %s: author name */
						__(
							'%s is disabled. Select another option.',
							'liveblog'
						),
						label
					);
				}
				return sprintf(
					/* translators: %s: one or more author names, separated by commas */
					__( '%s, selected.', 'liveblog' ),
					'initial-input-focus' === action
						? labels.join( ', ' )
						: label
				);
			default:
				return '';
		}
	},
	onFocus: ( {
		context,
		focused,
		options,
		label = '',
		selectValue,
		isDisabled,
		isAppleDevice,
	} ) => {
		const list = context === 'value' ? selectValue : options;
		if ( ! list?.length || ( context === 'menu' && ! isAppleDevice ) ) {
			return '';
		}
		const position = list.indexOf( focused ) + 1;

		if ( context === 'value' ) {
			return sprintf(
				/* translators: 1: author name, 2: position in the list, 3: number of items in the list */
				__( '%1$s focused, %2$d of %3$d.', 'liveblog' ),
				label,
				position,
				list.length
			);
		}

		return isDisabled
			? sprintf(
					/* translators: 1: author name, 2: position in the list, 3: number of items in the list */
					__( '%1$s, disabled, %2$d of %3$d.', 'liveblog' ),
					label,
					position,
					list.length
				)
			: sprintf(
					/* translators: 1: author name, 2: position in the list, 3: number of items in the list */
					__( '%1$s, %2$d of %3$d.', 'liveblog' ),
					label,
					position,
					list.length
				);
	},
	onFilter: ( { inputValue, resultsMessage } ) =>
		inputValue
			? sprintf(
					/* translators: 1: number of results, such as "3 results available", 2: search term */
					__( '%1$s for search term %2$s.', 'liveblog' ),
					resultsMessage,
					inputValue
				)
			: resultsMessage,
};

/**
 * Label each selected author's remove button in the site's language.
 *
 * @param {Object} props MultiValueRemove props.
 */
const MultiValueRemove = ( props ) => (
	<components.MultiValueRemove
		{ ...props }
		innerProps={ {
			...props.innerProps,
			'aria-label': sprintf(
				/* translators: %s: author name */
				__( 'Remove %s', 'liveblog' ),
				props.data.name
			),
		} }
	/>
);

/**
 * Whether new entries should start with the current user as author.
 * Controlled by the `liveblog_prefill_author_field` PHP filter.
 *
 * @param {Object} config Liveblog config.
 * @return {boolean} True when the author field should be prefilled.
 */
const shouldPrefillAuthor = ( config ) => config.prefill_author_field === '1';

/**
 * Get the authors the editor starts with.
 *
 * @param {Object|undefined} entry  Entry being edited, if any.
 * @param {Object}           config Liveblog config.
 * @return {Array} Initial authors.
 */
export const getInitialAuthors = ( entry, config ) => {
	if ( entry ) {
		return entry.authors;
	}
	return shouldPrefillAuthor( config ) ? [ config.current_user ] : [];
};

/**
 * Get the authors to keep in the editor after a new entry is published.
 * When prefill is off the field is cleared so the next entry does not
 * reuse the previous author by mistake.
 *
 * @param {Array}  authors Authors used for the entry just published.
 * @param {Object} config  Liveblog config.
 * @return {Array} Authors for the next entry.
 */
export const getAuthorsAfterPublish = ( authors, config ) =>
	shouldPrefillAuthor( config ) ? authors : [];

class EditorContainer extends Component {
	constructor( props ) {
		super( props );

		this.state = {
			suggestions: [],
			authors: getInitialAuthors( props.entry, props.config ),
			mode: 'editor',
			readOnly: false,
			rawText: props.entry ? props.entry.content : '',
			previewKey: 0,
			// Store the HTML content for the editor
			editorContent: props.entry ? props.entry.content : '',
		};
	}

	setReadOnly( state ) {
		this.setState( {
			readOnly: state,
		} );
	}

	getContent() {
		return this.state.editorContent;
	}

	/**
	 * Handle content changes from the Lexical editor.
	 *
	 * @param {string} htmlContent - The updated HTML content.
	 */
	onEditorChange( htmlContent ) {
		this.setState( {
			editorContent: htmlContent,
			rawText: html( htmlContent ),
		} );
	}

	/**
	 * Sync raw HTML text input back to editor content.
	 */
	syncRawTextToEditorContent() {
		this.setState( ( prevState ) => ( {
			editorContent: prevState.rawText,
			// Increment previewKey to force LexicalEditor to remount with new content
			previewKey: prevState.previewKey + 1,
		} ) );
	}

	/**
	 * Handle keyboard shortcuts.
	 *
	 * @param {KeyboardEvent} event - The keyboard event.
	 */
	handleKeyDown( event ) {
		// Ctrl+Enter (Windows/Linux) or Cmd+Enter (Mac) to publish
		if ( ( event.ctrlKey || event.metaKey ) && event.key === 'Enter' ) {
			event.preventDefault();
			this.publish();
		}
	}

	publish() {
		const { updateEntry, entry, entryEditClose, createEntry, isEditing } =
			this.props;
		const { authors, editorContent } = this.state;

		// We don't want an editor publishing empty entries
		// So we must check if there is any text within the editor
		// If we fail to find text then we should check for a valid
		// list of html elements, mainly visual for example images.
		const htmlregex =
			/<(img|picture|video|audio|canvas|svg|iframe|embed) ?.*>/;
		const textContent = editorContent.replace( /<[^>]*>/g, '' ).trim();
		if ( ! textContent && htmlregex.exec( editorContent ) === null ) {
			return;
		}

		const content = this.getContent();
		const authorIds = authors.map( ( author ) => author.id );
		const author = authorIds.length > 0 ? authorIds[ 0 ] : false;
		const contributors =
			authorIds.length > 1
				? authorIds.slice( 1, authorIds.length )
				: false;

		if ( isEditing ) {
			updateEntry( {
				id: entry.id,
				content,
				author,
				contributors,
			} );
			entryEditClose( entry.id );
			return;
		}

		createEntry( {
			content,
			author,
			contributors,
		} );

		// Clear editor content by incrementing previewKey to force remount
		this.setState( ( prevState ) => ( {
			editorContent: '',
			rawText: '',
			readOnly: false,
			previewKey: prevState.previewKey + 1,
			authors: getAuthorsAfterPublish(
				prevState.authors,
				this.props.config
			),
		} ) );
	}

	onSelectAuthorChange( value ) {
		this.setState( {
			authors: value,
		} );
	}

	getUsers( text ) {
		const { config } = this.props;
		const searchTerm = text || '';
		const isDefaultLoad = searchTerm.trim() === '';

		return new Promise( ( resolve ) => {
			getAuthors( searchTerm, config )
				.pipe(
					timeout( 10000 ),
					map( ( res ) => res.response )
				)
				.subscribe( {
					next: ( res ) => {
						let options = res || [];

						// Limit default results and add hint if there are more
						if ( isDefaultLoad && options.length > 10 ) {
							options = options.slice( 0, 10 );
							options.push( {
								id: '__hint__',
								key: '__hint__',
								name: __(
									'Type to search for more authors…',
									'liveblog'
								),
								isDisabled: true,
								isHint: true,
							} );
						}

						resolve( { options } );
					},
					error: () => {
						// Fail gracefully with empty options on error (e.g., 401)
						resolve( { options: [] } );
					},
				} );
		} );
	}

	getAuthorsForAutocomplete( text ) {
		const { config } = this.props;
		getAuthors( text, config )
			.pipe(
				timeout( 10000 ),
				map( ( res ) => res.response )
			)
			.subscribe( ( res ) =>
				this.setState( {
					suggestions: res.map( ( author ) => author ),
				} )
			);
	}

	getHashtags( text ) {
		const { config } = this.props;
		getHashtags( text, config )
			.pipe(
				timeout( 10000 ),
				map( ( res ) => res.response )
			)
			.subscribe( ( res ) =>
				this.setState( {
					suggestions: res.map( ( hashtag ) => hashtag ),
				} )
			);
	}

	filterCommandSuggestions( suggestions, filter ) {
		this.setState( {
			suggestions: suggestions.filter(
				( item ) => item.substring( 0, filter.length ) === filter
			),
		} );
	}

	filterEmojiSuggestions( suggestions, filter ) {
		this.setState( {
			suggestions: suggestions.filter(
				( item ) =>
					item.key.toString().substring( 0, filter.length ) === filter
			),
		} );
	}

	handleOnSearch( trigger, text ) {
		const { config } = this.props;

		switch ( trigger ) {
			case '@':
				this.getAuthorsForAutocomplete( text );
				break;
			case '#':
				this.getHashtags( text );
				break;
			case '/':
				this.filterCommandSuggestions(
					config.autocomplete[ 0 ].data,
					text
				);
				break;
			case ':':
				this.filterEmojiSuggestions(
					config.autocomplete[ 1 ].data,
					text
				);
				break;
			default:
				this.setState( { suggestions: [] } );
				break;
		}
	}

	handleImageUpload( file ) {
		const { config } = this.props;

		const formData = new FormData();
		formData.append( 'name', file.name );
		formData.append( 'action', 'upload-attachment' );
		formData.append( '_wpnonce', config.image_nonce );
		formData.append( 'async-upload', file );

		return new Promise( ( resolve, reject ) => {
			uploadImage( formData )
				.pipe(
					timeout( 60000 ),
					map( ( res ) => res.response )
				)
				.subscribe( {
					next: ( res ) => {
						const src = getImageSize(
							res.data.sizes,
							config.default_image_size
						);
						resolve( src );
					},
					error: ( err ) => reject( err ),
				} );
		} );
	}

	render() {
		const { suggestions, mode, authors, readOnly, previewKey } = this.state;

		const { isEditing, config } = this.props;

		return (
			// Catches Ctrl/Cmd+Enter bubbling up from the focusable fields inside.
			// eslint-disable-next-line jsx-a11y/no-static-element-interactions
			<div
				className="liveblog-editor-container"
				onKeyDown={ this.handleKeyDown.bind( this ) }
			>
				{ ! isEditing && (
					<h1 className="liveblog-editor-title">
						{ __( 'Add new entry', 'liveblog' ) }
					</h1>
				) }
				<div className="liveblog-editor-tabs">
					<button
						className={ `liveblog-editor-tab ${
							mode === 'editor' ? 'is-active' : ''
						}` }
						onClick={ () => this.setState( { mode: 'editor' } ) }
					>
						{ _x( 'Visual', 'editor mode', 'liveblog' ) }
					</button>
					<button
						className={ `liveblog-editor-tab ${
							mode === 'raw' ? 'is-active' : ''
						}` }
						onClick={ () => this.setState( { mode: 'raw' } ) }
					>
						{ _x( 'Text', 'editor mode', 'liveblog' ) }
					</button>
					<button
						className={ `liveblog-editor-tab ${
							mode === 'preview' ? 'is-active' : ''
						}` }
						onClick={ () => this.setState( { mode: 'preview' } ) }
					>
						{ _x( 'Preview', 'editor mode', 'liveblog' ) }
					</button>
				</div>
				{ mode === 'preview' && (
					<PreviewContainer
						key={ previewKey }
						config={ config }
						getEntryContent={ () => this.getContent() }
					/>
				) }
				{ mode === 'editor' && (
					<React.Suspense
						fallback={
							<div className="liveblog-editor-loading">
								{ __( 'Loading editor…', 'liveblog' ) }
							</div>
						}
					>
						<LexicalEditor
							key={ previewKey }
							initialContent={ this.state.editorContent }
							onChange={ this.onEditorChange.bind( this ) }
							readOnly={ readOnly }
							suggestions={ suggestions }
							onSearch={ ( trigger, text ) =>
								this.handleOnSearch( trigger, text )
							}
							handleImageUpload={ this.handleImageUpload.bind(
								this
							) }
						/>
					</React.Suspense>
				) }
				{ mode === 'raw' && (
					<HTMLInput
						value={ this.state.rawText }
						onChange={ ( text ) => {
							this.setState( { rawText: text }, () => {
								this.syncRawTextToEditorContent();
							} );
						} }
						height="275px"
						width="100%"
					/>
				) }
				<h2 className="liveblog-editor-subTitle">
					{ __( 'Authors:', 'liveblog' ) }
				</h2>
				<Async
					classNamePrefix="liveblog-select"
					aria-label={ __( 'Entry authors', 'liveblog' ) }
					isMulti={ true }
					value={ authors }
					getOptionValue={ ( option ) => option.key }
					getOptionLabel={ ( option ) => option.name }
					onChange={ this.onSelectAuthorChange.bind( this ) }
					components={ {
						Option: AuthorSelectOption,
						MultiValueRemove,
					} }
					isRtl={ isRTL() }
					placeholder={ __( 'Select authors…', 'liveblog' ) }
					loadingMessage={ () =>
						__( 'Loading authors…', 'liveblog' )
					}
					ariaLiveMessages={ ariaLiveMessages }
					screenReaderStatus={ ( { count } ) =>
						sprintf(
							/* translators: %d: number of matching authors */
							_n(
								'%d result available',
								'%d results available',
								count,
								'liveblog'
							),
							count
						)
					}
					loadOptions={ this.getUsers.bind( this ) }
					defaultOptions={ true }
					isClearable={ false }
					cacheOptions={ false }
					isOptionDisabled={ ( option ) => option.isDisabled }
					noOptionsMessage={ ( { inputValue } ) =>
						inputValue
							? __( 'No authors matched', 'liveblog' )
							: __( 'Loading authors…', 'liveblog' )
					}
				/>
				<button
					className="liveblog-btn liveblog-publish-btn"
					onClick={ this.publish.bind( this ) }
				>
					{ isEditing
						? __( 'Update entry', 'liveblog' )
						: __( 'Publish entry', 'liveblog' ) }
				</button>
			</div>
		);
	}
}

EditorContainer.propTypes = {
	config: PropTypes.object,
	updateEntry: PropTypes.func,
	entry: PropTypes.object,
	entryEditClose: PropTypes.func,
	createEntry: PropTypes.func,
	isEditing: PropTypes.bool,
	authors: PropTypes.array,
	getAuthors: PropTypes.func,
};

const mapStateToProps = ( state ) => state;

const mapDispatchToProps = ( dispatch ) =>
	bindActionCreators(
		{
			...apiActions,
			...userActions,
		},
		dispatch
	);

export default connect(
	mapStateToProps,
	mapDispatchToProps
)( EditorContainer );
