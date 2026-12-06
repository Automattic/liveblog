import React from 'react';
import PropTypes from 'prop-types';
import { _n, sprintf } from '@wordpress/i18n';

const UpdateButton = ( { polling, click } ) => {
	if ( ! polling.length > 0 ) {
		return false;
	}

	return (
		<div className="liveblog-update-btn-container">
			<button
				className="liveblog-btn liveblog-update-btn"
				onClick={ click }
			>
				{ sprintf(
					/* translators: %d: number of new entries. */
					_n(
						'%d new entry available',
						'%d new entries available',
						polling.length,
						'liveblog'
					),
					polling.length
				) }
			</button>
		</div>
	);
};

UpdateButton.propTypes = {
	polling: PropTypes.array,
	click: PropTypes.func,
};

export default UpdateButton;
