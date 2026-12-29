import { __ } from '@wordpress/i18n';
import { requestHeaders } from './request';

export function initFeedback( root: HTMLElement ) {
	const feedback = root.querySelector< HTMLElement >(
		'[data-itsdz-feedback]'
	);
	const restUrl = root.dataset.restUrl;

	if ( ! feedback || ! restUrl ) {
		return;
	}

	const status = feedback.querySelector< HTMLElement >(
		'[data-itsdz-feedback-status]'
	);
	const buttons =
		feedback.querySelectorAll< HTMLButtonElement >( '[data-helpful]' );

	const form = feedback.querySelector< HTMLFormElement >(
		'[data-itsdz-feedback-form]'
	);
	const setStatus = ( message: string ) => {
		if ( status ) {
			status.textContent = message;
		}
	};
	let vote: { id: number; token: string } | null = null;

	form?.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		const comment = form.querySelector( 'textarea' )?.value.trim();
		const submit = form.querySelector( 'button' );

		if ( ! comment || ! vote || ! submit ) {
			return;
		}

		submit.disabled = true;

		try {
			const response = await fetch( `${ restUrl }feedback/comment`, {
				method: 'POST',
				headers: requestHeaders( root ),
				body: JSON.stringify( { ...vote, comment } ),
			} );

			if ( ! response.ok ) {
				throw new Error();
			}

			form.hidden = true;
			setStatus( __( 'Thank you for your feedback.', 'itsmanzur-docs' ) );
		} catch {
			submit.disabled = false;
			setStatus(
				__(
					'Feedback could not be sent. Please try again.',
					'itsmanzur-docs'
				)
			);
		}
	} );

	buttons.forEach( ( button ) => {
		button.addEventListener( 'click', async () => {
			buttons.forEach( ( item ) => ( item.disabled = true ) );
			if ( status ) {
				status.textContent = __(
					'Sending feedback…',
					'itsmanzur-docs'
				);
			}

			try {
				const response = await fetch( `${ restUrl }feedback`, {
					method: 'POST',
					headers: requestHeaders( root ),
					body: JSON.stringify( {
						article_id: Number( feedback.dataset.articleId ),
						helpful: button.dataset.helpful === 'true',
					} ),
				} );

				if ( ! response.ok ) {
					throw new Error();
				}

				setStatus(
					__( 'Thank you for your feedback.', 'itsmanzur-docs' )
				);

				if ( form && button.dataset.helpful === 'false' ) {
					vote = await response.json();
					form.hidden = false;
					form.querySelector( 'textarea' )?.focus();
				}
			} catch {
				if ( status ) {
					status.textContent = __(
						'Feedback could not be sent. Please try again.',
						'itsmanzur-docs'
					);
				}
				buttons.forEach( ( item ) => ( item.disabled = false ) );
			}
		} );
	} );
}
