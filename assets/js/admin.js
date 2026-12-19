function addRoutingRule( containerId = 'nsl-routing-rules' ) {
	const container = document.getElementById( containerId );
	if ( ! container) {
		return;
	}
	const html = `
		<div style="display: flex; gap: 10px; margin-bottom: 10px; align-items: center;">
			<select name="routing_type[]" class="nsl-input" style="width: 120px;">
				<option value="country">Country</option>
				<option value="device">Device</option>
			</select>
			<input type="text" name="routing_value[]" placeholder="US, Mobile, etc." class="nsl-input" style="width: 150px;" required>
			<input type="url" name="routing_url[]" placeholder="https://..." class="nsl-input" style="flex: 1;" required>
			<button type="button" class="nexura-btn" style="color: red; border: 1px solid red; background: transparent;" onclick="this.parentElement.remove()">X</button>
		</div>
	`;
	container.insertAdjacentHTML( 'beforeend', html );
}

function addRoutingRuleEdit() {
	addRoutingRule( 'nsl-routing-rules-edit' );
}

function nslCopyLink( url ) {
	const done = function () {
		window.alert( 'Copied!' );
	};
	const fallback = function () {
		// navigator.clipboard is only available on HTTPS and localhost.
		const field = document.createElement( 'textarea' );
		field.value = url;
		field.style.position = 'fixed';
		field.style.opacity = '0';
		document.body.appendChild( field );
		field.select();
		const copied = document.execCommand( 'copy' );
		field.remove();
		if ( copied ) {
			done();
		} else {
			window.prompt( 'Copy:', url );
		}
	};
	if ( navigator.clipboard && window.isSecureContext ) {
		navigator.clipboard.writeText( url ).then( done, fallback );
	} else {
		fallback();
	}
}

function nslOpenQrModal( url, title, slug ) {
	const modal = document.getElementById( 'nsl-qr-modal' );
	const canvas = document.getElementById( 'nsl-qr-canvas' );
	if ( ! modal || ! canvas || 'undefined' === typeof NexuraQRCode ) {
		return;
	}
	document.getElementById( 'nsl-qr-title' ).textContent = title || 'QR Code';
	document.getElementById( 'nsl-qr-url' ).textContent = url;
	modal.dataset.slug = slug || 'short-link';
	try {
		NexuraQRCode.drawToCanvas( canvas, url, 1024 );
	} catch ( error ) {
		window.alert( error.message );
		return;
	}
	modal.classList.add( 'active' );
}

function nslCloseQrModal() {
	const modal = document.getElementById( 'nsl-qr-modal' );
	if ( modal ) {
		modal.classList.remove( 'active' );
	}
}

function nslDownloadQr() {
	const modal = document.getElementById( 'nsl-qr-modal' );
	const canvas = document.getElementById( 'nsl-qr-canvas' );
	if ( ! canvas ) {
		return;
	}
	const slug = ( modal && modal.dataset.slug ) ? modal.dataset.slug.replace( /[^a-zA-Z0-9_-]/g, '-' ) : 'short-link';
	const link = document.createElement( 'a' );
	link.download = 'qr-' + slug + '.png';
	link.href = canvas.toDataURL( 'image/png' );
	link.click();
}

jQuery( document ).ready(
	function ($) {
		if ($( '#nsl-clicks-details-table' ).length > 0) {
			$( '#nsl-clicks-details-table' ).DataTable(
				{
					"pageLength": 10,
					"lengthMenu": [[10, 25, 50, 100, -1], [10, 25, 50, 100, "All"]],
					"language": {
						"search": "Search:",
						"lengthMenu": "Show _MENU_ entries"
					},
					"order": [[5, "desc"]]
				}
			);
		}
	}
);
