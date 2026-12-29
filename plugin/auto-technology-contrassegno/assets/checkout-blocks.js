/* Aggiunge l'importo del supplemento al metodo "Pagamento alla consegna" nel checkout a blocchi. */
( function () {
	const registry = window.wc && window.wc.wcBlocksRegistry;
	if ( ! registry ) {
		return;
	}
	const cod = registry.getPaymentMethods().cod;
	if ( ! cod ) {
		return;
	}
	const { createElement: el, cloneElement, Fragment } = window.wp.element;
	const { useSelect } = window.wp.data;

	const useData = () =>
		useSelect( ( select ) => {
			const cart = select( 'wc/store/cart' ).getCartData();
			return ( cart.extensions || {} )[ 'auto-technology-contrassegno' ] || {};
		}, [] );

	const Label = ( props ) => {
		const data = useData();
		return el(
			Fragment,
			null,
			cloneElement( cod.label, props ),
			data.breve ? el( 'span', { className: 'atc-importo' }, '\u00a0(' + data.breve + ')' ) : null
		);
	};

	const Content = ( props ) => {
		const data = useData();
		return el(
			Fragment,
			null,
			cloneElement( cod.content, props ),
			data.riga ? el( 'p', { className: 'atc-riga' }, data.riga ) : null
		);
	};

	/*
	 * WooCommerce comunica il metodo al server solo quando cambia: non al primo caricamento, e con clic
	 * molto rapidi le risposte possono accavallarsi. A pagina ferma, se il server ha calcolato il totale
	 * con un metodo diverso da quello selezionato, lo si riallinea (al massimo tre tentativi per metodo).
	 */
	const { extensionCartUpdate } = window.wc.blocksCheckout;
	let attesa;
	let ultimo = '';
	let tentativi = 0;
	window.wp.data.subscribe( () => {
		clearTimeout( attesa );
		attesa = setTimeout( () => {
			const store = window.wp.data.select( 'wc/store/payment' );
			const metodo = store ? store.getActivePaymentMethod() : '';
			const data = ( window.wp.data.select( 'wc/store/cart' ).getCartData().extensions || {} )[ 'auto-technology-contrassegno' ];
			if ( ! metodo || ! data || data.metodo === metodo ) {
				tentativi = 0;
				return;
			}
			tentativi = metodo === ultimo ? tentativi + 1 : 1;
			ultimo = metodo;
			if ( tentativi <= 3 ) {
				extensionCartUpdate( { namespace: 'auto-technology-contrassegno', data: { metodo } } );
			}
		}, 700 );
	} );

	// Stesso metodo nativo "cod", registrato di nuovo con etichetta e descrizione arricchite.
	registry.registerPaymentMethod( {
		name: cod.name,
		label: el( Label ),
		content: el( Content ),
		edit: cod.edit,
		ariaLabel: cod.ariaLabel,
		canMakePayment: cod.canMakePaymentFromConfig,
		paymentMethodId: cod.paymentMethodId,
		supports: { features: cod.supports.features },
	} );
} )();
