/**
 * 核心「设置 → 连接器」里的自定义连接器卡片。
 *
 * 这是无构建步骤的 ES 模块：依赖 @wordpress/connectors 通过 wp_register_script_module
 * 声明，其余组件从 window.wp.* 读取。用 createElement 代替 JSX。
 */

import {
	__experimentalRegisterConnector,
	__experimentalConnectorItem as ConnectorItem,
} from '@wordpress/connectors';

const {
	TextControl,
	Button,
	RadioControl,
	SelectControl,
	CheckboxControl,
	__experimentalHStack: HStack,
	__experimentalVStack: VStack,
} = window.wp.components;
const { useState, useEffect, useRef, createElement: h, Fragment } = window.wp.element;
const { __, sprintf } = window.wp.i18n;
const { useSelect, useDispatch } = window.wp.data;

const TEXT_DOMAIN = 'alexblair-ai-failover-connector';
const t = ( text ) => __( text, TEXT_DOMAIN );

const KEY = 'connectors_ai_alexblair_ai_failover_api_key';
const BASE = 'alexblair_ai_failover_base_url';
const NAME = 'alexblair_ai_failover_display_name';
const MODE = 'alexblair_ai_failover_model_mode';
const MANUAL = 'alexblair_ai_failover_manual_models';
const HEADERS = 'alexblair_ai_failover_headers';
const TIMEOUT = 'alexblair_ai_failover_timeout';
const SSL = 'alexblair_ai_failover_sslverify';
const NO_THINKING = 'alexblair_ai_failover_disable_thinking';
const R1 = 'alexblair_ai_failover_enable_r1_format';
const IMAGES = 'alexblair_ai_failover_supports_images';
const DETECTED = 'alexblair_ai_failover_detected_provider';
const PRESET = 'alexblair_ai_failover_preset';
const LOCALE = 'alexblair_ai_failover_locale';

const DEFAULT_BASE = 'http://localhost:11434/v1';

const PROVIDER_ICONS = {
	ollama: new URL( './providers/ollama.svg', import.meta.url ).href,
	vllm: new URL( './providers/vllm.svg', import.meta.url ).href,
	lmstudio: new URL( './providers/lmstudio.svg', import.meta.url ).href,
};
const PROVIDER_NAMES = {
	ollama: 'Ollama',
	vllm: 'vLLM',
	lmstudio: 'LM Studio',
};
const PRESET_GROUP_LABELS = {
	domestic: '[国内直连] ',
	plan: '[Plan] ',
	anthropic: '[Anthropic] ',
	aggregator: '[聚合] ',
	global: '[国际] ',
};

const headersToObject = ( rows ) => {
	const out = {};
	rows.forEach( ( row ) => {
		const key = ( row.key || '' ).trim().toLowerCase();
		const value = ( row.value || '' ).trim();
		if ( key && value ) {
			out[ key ] = value;
		}
	} );
	return out;
};

const objectToHeaders = ( value ) => {
	if ( ! value || typeof value !== 'object' || Array.isArray( value ) ) {
		return [];
	}
	return Object.keys( value ).map( ( key ) => ( { key, value: String( value[ key ] ) } ) );
};

function AiConnectorCard( { name, description, logo } ) {
	const [ expanded, setExpanded ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ testing, setTesting ] = useState( false );
	const [ connected, setConnected ] = useState( false );
	const [ testResult, setTestResult ] = useState( null );
	const [ availableModels, setAvailableModels ] = useState( [] );
	const [ detected, setDetected ] = useState( null );
	const [ presets, setPresets ] = useState( [] );
	const [ preset, setPreset ] = useState( '' );
	const [ locale, setLocale ] = useState( '' );

	const current = useSelect( ( select ) => {
		const record = select( 'core' ).getEntityRecord( 'root', 'site' );
		if ( ! record ) {
			return null;
		}
		return {
			apiKey: record[ KEY ] ?? '',
			baseUrl: record[ BASE ] ?? DEFAULT_BASE,
			displayName: record[ NAME ] ?? 'AlexBlair AI Failover Connector',
			mode: record[ MODE ] ?? 'api',
			manual: record[ MANUAL ] ?? '',
			headers: record[ HEADERS ] ?? {},
			timeout: record[ TIMEOUT ] ?? 20,
			sslverify: record[ SSL ] ?? true,
			noThinking: record[ NO_THINKING ] ?? false,
			r1: record[ R1 ] ?? false,
			images: record[ IMAGES ] ?? false,
			detected: record[ DETECTED ] ?? '',
			preset: record[ PRESET ] ?? '',
			locale: record[ LOCALE ] ?? '',
		};
	}, [] );

	const [ temp, setTemp ] = useState( {
		apiKey: '',
		baseUrl: DEFAULT_BASE,
		displayName: 'AlexBlair AI Failover Connector',
		mode: 'api',
		selectedModels: [],
		extraModels: '',
		headers: [],
		timeout: 20,
		sslverify: true,
		noThinking: false,
		r1: false,
		images: false,
	} );
	const hydrated = useRef( false );
	const modelsHydrated = useRef( false );

	const setField = ( field, value ) => setTemp( ( prev ) => ( { ...prev, [ field ]: value } ) );

	// 首次把已保存的设置灌入本地表单。
	useEffect( () => {
		if ( ! current || hydrated.current ) {
			return;
		}
		const savedModels = String( current.manual || '' )
			.split( ',' )
			.map( ( item ) => item.trim() )
			.filter( Boolean );
		setTemp( {
			apiKey: current.apiKey || '',
			baseUrl: current.baseUrl || DEFAULT_BASE,
			displayName: current.displayName || 'AlexBlair AI Failover Connector',
			mode: current.mode || 'api',
			selectedModels: savedModels,
			extraModels: '',
			headers: objectToHeaders( current.headers ),
			timeout: current.timeout || 20,
			sslverify: !! current.sslverify,
			noThinking: !! current.noThinking,
			r1: !! current.r1,
			images: !! current.images,
		} );
		setDetected( current.detected || null );
		setPreset( current.preset || '' );
		setLocale( current.locale || '' );
		hydrated.current = true;
	}, [ current ] );

	// 从 REST 读取服务商预设（models.dev 数据，随插件打包）。
	useEffect( () => {
		let active = true;
		window.wp
			.apiFetch( { path: '/alexblair-ai-failover-connector/v1/presets' } )
			.then( ( data ) => {
				if ( active && data.success && Array.isArray( data.presets ) ) {
					setPresets( data.presets );
				}
			} )
			.catch( () => {} );
		return () => {
			active = false;
		};
	}, [] );

	useEffect( () => {
		if ( current && current.apiKey && current.baseUrl ) {
			setConnected( true );
		}
	}, [ current ] );

	const headersJson = JSON.stringify( temp.headers );

	// 输入即探测：地址、Key 或请求头变化后 500ms 自动请求 /models。
	useEffect( () => {
		if ( ! temp.baseUrl ) {
			return undefined;
		}
		let active = true;
		const timer = setTimeout( () => {
			window.wp
				.apiFetch( {
					path: '/alexblair-ai-failover-connector/v1/test-connection',
					method: 'POST',
					data: {
						base_url: temp.baseUrl,
						api_key: temp.apiKey,
						headers: JSON.parse( headersJson ),
						preset: preset,
					},
				} )
				.then( ( data ) => {
					if ( ! active ) {
						return;
					}
					if ( data.success && Array.isArray( data.data ) ) {
						setAvailableModels( data.data );
						setDetected( data.provider || null );
					} else {
						setAvailableModels( [] );
						setDetected( null );
					}
				} )
				.catch( () => {
					if ( ! active ) {
						return;
					}
					setAvailableModels( [] );
					setDetected( null );
				} );
		}, 500 );

		return () => {
			active = false;
			clearTimeout( timer );
		};
	}, [ temp.baseUrl, temp.apiKey, headersJson ] );

	// 已保存的手工模型列表：探测结果到达后，把能匹配的拆成勾选框 + 额外模型。
	useEffect( () => {
		if ( ! current || availableModels.length === 0 || modelsHydrated.current ) {
			return;
		}
		const saved = String( current.manual || '' )
			.split( ',' )
			.map( ( item ) => item.trim() )
			.filter( Boolean );
		const ids = availableModels.map( ( model ) => model.id );
		const selected = saved.filter( ( id ) => ids.includes( id ) );
		const extra = saved.filter( ( id ) => ! ids.includes( id ) );
		setField( 'selectedModels', selected );
		setField( 'extraModels', extra.join( ', ' ) );
		modelsHydrated.current = true;
	}, [ current, availableModels ] );

	const { saveEntityRecord } = useDispatch( 'core' );
	const { createSuccessNotice, createErrorNotice } = useDispatch( 'core/notices' );

	const manualList = () => {
		const extra = temp.extraModels
			.split( ',' )
			.map( ( item ) => item.trim() )
			.filter( Boolean );
		return [ ...new Set( [ ...temp.selectedModels, ...extra ] ) ].join( ', ' );
	};

	const applyPreset = ( id ) => {
		setPreset( id );
		const found = presets.find( ( item ) => item.id === id );
		if ( ! found ) {
			return;
		}
		setField( 'baseUrl', found.base_url );
		setField( 'displayName', found.name );
		setField( 'extraModels', ( found.models || [] ).join( ', ' ) );
	};

	const handleTest = async () => {
		setTesting( true );
		setTestResult( null );
		try {
			const data = await window.wp.apiFetch( {
				path: '/alexblair-ai-failover-connector/v1/test-connection',
				method: 'POST',
				data: {
					base_url: temp.baseUrl,
					api_key: temp.apiKey,
					headers: JSON.parse( headersJson ),
					preset: preset,
				},
			} );
			if ( ! data.success || ! Array.isArray( data.data ) ) {
				throw new Error( data.message || t( 'Connection failed.' ) );
			}
			setAvailableModels( data.data );
			setDetected( data.provider || null );
			const providerName = PROVIDER_NAMES[ data.provider ];
			const message = providerName
				? sprintf( t( 'Connected: detected %2$d models via %1$s.' ), providerName, data.data.length )
				: sprintf( t( 'Connected: %d models detected.' ), data.data.length );
			setTestResult( { ok: true, message } );
			createSuccessNotice( message, { type: 'snackbar' } );
		} catch ( error ) {
			const message = sprintf( t( 'Connection failed: %s' ), error.message || String( error ) );
			setTestResult( { ok: false, message } );
			createErrorNotice( message, { type: 'snackbar' } );
		} finally {
			setTesting( false );
		}
	};

	const handleSave = async () => {
		setBusy( true );
		try {
			// 核心会把 Key 掩码返回（••••xxxx），不要把掩码写回去。
			const masked = ( temp.apiKey || '' ).trim().startsWith( '\u2022' );
			const payload = {
				[ BASE ]: ( temp.baseUrl || '' ).trim() || DEFAULT_BASE,
				[ NAME ]: ( temp.displayName || '' ).trim() || 'AlexBlair AI Failover Connector',
				[ MODE ]: temp.mode,
				[ MANUAL ]: manualList(),
				[ HEADERS ]: headersToObject( temp.headers ),
				[ TIMEOUT ]: parseInt( temp.timeout, 10 ) || 20,
				[ SSL ]: !! temp.sslverify,
				[ NO_THINKING ]: !! temp.noThinking,
				[ R1 ]: !! temp.r1,
				[ IMAGES ]: !! temp.images,
				[ DETECTED ]: detected || '',
				[ PRESET ]: preset,
			};
			if ( ! masked ) {
				payload[ KEY ] = ( temp.apiKey || '' ).trim();
			}
			await saveEntityRecord( 'root', 'site', payload, { throwOnError: true } );
			setConnected( true );
			setExpanded( false );
			hydrated.current = false;
			modelsHydrated.current = false;
			createSuccessNotice( t( 'Connector settings saved.' ), { type: 'snackbar' } );
		} catch ( error ) {
			createErrorNotice( t( 'Save failed. Please check the settings.' ), { type: 'snackbar' } );
		} finally {
			setBusy( false );
		}
	};

	const handleRemove = async () => {
		setBusy( true );
		try {
			await saveEntityRecord(
				'root',
				'site',
				{
					[ KEY ]: '',
					[ BASE ]: '',
					[ NAME ]: 'AlexBlair AI Failover Connector',
					[ MODE ]: 'api',
					[ MANUAL ]: '',
					[ HEADERS ]: {},
					[ TIMEOUT ]: 20,
					[ SSL ]: true,
					[ NO_THINKING ]: false,
					[ R1 ]: false,
					[ IMAGES ]: false,
					[ DETECTED ]: '',
					[ PRESET ]: '',
				},
				{ throwOnError: true }
			);
			setConnected( false );
			setExpanded( false );
			hydrated.current = false;
			modelsHydrated.current = false;
			createSuccessNotice( t( 'Connector removed.' ), { type: 'snackbar' } );
		} catch ( error ) {
			createErrorNotice( t( 'Removal failed.' ), { type: 'snackbar' } );
		} finally {
			setBusy( false );
		}
	};

	const brandName = PROVIDER_NAMES[ detected ];
	const resolvedName = brandName ? sprintf( '%1$s (%2$s)', brandName, name ) : name;
	const iconUrl = PROVIDER_ICONS[ detected ];
	const resolvedLogo = iconUrl
		? h( 'img', { src: iconUrl, alt: '', width: 40, height: 40 } )
		: logo;

	const badge = connected
		? h(
			'span',
			{
				style: {
					color: '#345b37',
					backgroundColor: '#eff8f0',
					padding: '4px 12px',
					borderRadius: '2px',
					fontSize: '13px',
				},
			},
			t( 'Connected' )
		)
		: null;

	const toggleLabel = testing
		? t( 'Checking…' )
		: expanded
			? t( 'Cancel' )
			: connected
				? t( 'Edit' )
				: t( 'Set up' );

	const headerRows = temp.headers.map( ( row, index ) =>
		h(
			HStack,
			{ key: index, spacing: 2 },
			h( TextControl, {
				__next40pxDefaultSize: true,
				placeholder: t( 'Header name' ),
				value: row.key,
				onChange: ( value ) => {
					const next = [ ...temp.headers ];
					next[ index ].key = value;
					setField( 'headers', next );
				},
			} ),
			h( TextControl, {
				__next40pxDefaultSize: true,
				placeholder: t( 'Value' ),
				value: row.value,
				onChange: ( value ) => {
					const next = [ ...temp.headers ];
					next[ index ].value = value;
					setField( 'headers', next );
				},
			} ),
			h(
				Button,
				{
					variant: 'secondary',
					onClick: () => setField( 'headers', temp.headers.filter( ( _, i ) => i !== index ) ),
				},
				t( 'Remove' )
			)
		)
	);

	const modelCheckboxes = availableModels.map( ( model ) =>
		h( CheckboxControl, {
			key: model.id,
			label: model.id,
			checked: temp.selectedModels.includes( model.id ),
			onChange: ( checked ) =>
				setField(
					'selectedModels',
					checked
						? [ ...temp.selectedModels, model.id ]
						: temp.selectedModels.filter( ( id ) => id !== model.id )
				),
		} )
	);

	const children = expanded
		? h(
			VStack,
			{ spacing: 4, className: 'connector-settings', style: { marginTop: '16px' } },
			h( SelectControl, {
				label: t( 'Interface language' ),
				value: locale,
				options: [
					{ label: t( 'Follow WordPress' ), value: '' },
					{ label: t( 'Simplified Chinese' ), value: 'zh_CN' },
					{ label: t( 'Traditional Chinese' ), value: 'zh_TW' },
					{ label: t( 'English' ), value: 'en_US' },
				],
				onChange: ( value ) => setLocale( value ),
				help: t( 'Changes take effect after saving and reloading the page.' ),
			} ),
			h( SelectControl, {
				label: t( 'Provider preset' ),
				value: preset,
				options: [
					{ label: t( 'Custom / enter manually' ), value: '' },
					...presets.map( ( item ) => ( {
						label: ( PRESET_GROUP_LABELS[ item.group ] || '' ) + item.name,
						value: item.id,
					} ) ),
				],
				onChange: applyPreset,
				help: t( 'Selecting a preset fills in the base URL, display name and recommended models; just enter the API key. Source: models.dev (MIT).' ),
			} ),
			h( TextControl, {
				__next40pxDefaultSize: true,
				label: t( 'API base URL (including /v1)' ),
				value: temp.baseUrl,
				onChange: ( value ) => setField( 'baseUrl', value ),
				placeholder: DEFAULT_BASE,
				help: t( 'Models are detected automatically after typing; local and private addresses are supported.' ),
			} ),
			h( TextControl, {
				__next40pxDefaultSize: true,
				label: t( 'Display name' ),
				value: temp.displayName,
				onChange: ( value ) => setField( 'displayName', value ),
			} ),
			h( TextControl, {
				__next40pxDefaultSize: true,
				label: t( 'API Key' ),
				value: temp.apiKey,
				onChange: ( value ) => setField( 'apiKey', value ),
				type: 'text',
				autoComplete: 'off',
				help: t( 'Optional. Leave blank to keep the saved key.' ),
			} ),
			h(
				HStack,
				{ alignment: 'flex-end', justify: 'space-between', spacing: 4 },
				h( RadioControl, {
					label: t( 'Model selection mode' ),
					selected: temp.mode,
					options: [
						{ label: t( 'Auto-detect all models' ), value: 'api' },
						{ label: t( 'Specify models manually' ), value: 'manual' },
					],
					onChange: ( value ) => setField( 'mode', value ),
				} ),
				h(
					Button,
					{
						variant: 'secondary',
						onClick: handleTest,
						disabled: testing || busy,
						isBusy: testing,
					},
					t( 'Test connection' )
				)
			),
			testResult
				? h(
					'div',
					{
						style: {
							fontSize: '13px',
							color: testResult.ok ? '#2e7d32' : '#d32f2f',
							backgroundColor: testResult.ok ? '#edf7ed' : '#fdeded',
							padding: '8px 12px',
						},
					},
					testResult.message
				)
				: null,
			temp.mode === 'manual'
				? h(
					VStack,
					{ spacing: 2 },
					availableModels.length > 0
						? h( Fragment, null, h( 'span', { style: { fontWeight: 600 } }, t( 'Detected models (select to enable)' ) ), ...modelCheckboxes )
						: null,
					h( TextControl, {
						__next40pxDefaultSize: true,
						label: t( 'Other models' ),
						value: temp.extraModels,
						onChange: ( value ) => setField( 'extraModels', value ),
						placeholder: 'llama3.2, mistral',
						help: t( 'Comma-separated model IDs not listed above.' ),
					} )
				)
				: null,
			h(
				'details',
				{ style: { marginTop: '16px', borderTop: '1px solid #eee', paddingTop: '16px' } },
				h( 'summary', { style: { fontWeight: 600, cursor: 'pointer' } }, t( 'Advanced options' ) ),
				h(
					VStack,
					{ spacing: 4, style: { marginTop: '12px' } },
					h( TextControl, {
						__next40pxDefaultSize: true,
						type: 'number',
						label: t( 'Timeout (seconds, 5–120)' ),
						value: temp.timeout,
						onChange: ( value ) => setField( 'timeout', value ),
					} ),
					h( CheckboxControl, {
						label: t( 'Verify SSL certificate' ),
						checked: temp.sslverify,
						onChange: ( value ) => setField( 'sslverify', value ),
					} ),
					h( CheckboxControl, {
						label: t( 'Disable thinking / reasoning blocks' ),
						checked: temp.noThinking,
						onChange: ( value ) => setField( 'noThinking', value ),
						help: t( 'For reasoning models such as Qwen and DeepSeek-R1.' ),
					} ),
					h( CheckboxControl, {
						label: t( 'Enable R1 message format' ),
						checked: temp.r1,
						onChange: ( value ) => setField( 'r1', value ),
						help: t( 'Fold the system prompt into the first user message.' ),
					} ),
					h( CheckboxControl, {
						label: t( 'Model supports image input' ),
						checked: temp.images,
						onChange: ( value ) => setField( 'images', value ),
					} ),
					h( 'span', { style: { fontWeight: 600 } }, t( 'Custom request headers' ) ),
					...headerRows,
					h(
						Button,
						{
							variant: 'secondary',
							size: 'small',
							onClick: () => setField( 'headers', [ ...temp.headers, { key: '', value: '' } ] ),
						},
						t( 'Add header' )
					)
				)
			),
			h(
				HStack,
				{ justify: 'space-between', style: { width: '100%' } },
				h(
					Button,
					{
						variant: 'primary',
						disabled: busy,
						isBusy: busy,
						onClick: handleSave,
					},
					t( 'Save' )
				),
				connected
					? h(
						Button,
						{ variant: 'link', isDestructive: true, onClick: handleRemove, disabled: busy },
						t( 'Remove connector' )
					)
					: null
			)
		)
		: null;

	return h(
		ConnectorItem,
		{
			logo: resolvedLogo,
			name: resolvedName,
			description,
			actionArea: h(
				HStack,
				{ spacing: 3, expanded: false },
				badge,
				h(
					Button,
					{
						variant: expanded || connected ? 'tertiary' : 'secondary',
						size: 'compact',
						onClick: () => setExpanded( ! expanded ),
						disabled: busy,
						isBusy: busy,
					},
					toggleLabel
				)
			),
		},
		children
	);
}

__experimentalRegisterConnector( 'alexblair_ai_failover', { render: AiConnectorCard } );
