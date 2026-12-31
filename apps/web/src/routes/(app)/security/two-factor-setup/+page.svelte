<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { createForm, Field, Form, reset, setErrors, submit } from '@formisch/svelte';
	import {
		confirmTwoFactor,
		enableTwoFactor,
		getConfirmedPasswordStatus,
		getTwoFactorQrCode,
		getTwoFactorRecoveryCodes,
		getTwoFactorSecretKey
	} from '#lib/api/auth.js';
	import { isApiError } from '#lib/api/client.js';
	import { applyApiErrors } from '#lib/forms/api-errors.js';
	import { confirmTwoFactorSchema, type ConfirmTwoFactorFormValues } from '#lib/schemas/auth.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import PasswordConfirmPanel from '#lib/components/security/password-confirm-panel.svelte';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import TwoFactorCodeInput from '#lib/components/security/two-factor-code-input.svelte';
	import { Label } from '#lib/components/ui/label/index.js';
	import { Skeleton } from '#lib/components/ui/skeleton/index.js';

	type SetupStep =
		| 'ready'
		| 'loading'
		| 'confirm-password'
		| 'verify'
		| 'recovery'
		| 'complete'
		| 'error';

	let step = $state<SetupStep>('ready');
	let loadingKind = $state<'setup' | 'recovery'>('setup');
	let pendingResume = $state<'start' | 'confirm' | 'recovery'>('start');
	let pendingVerificationCode = $state('');
	let qrSvg = $state('');
	let secretKey = $state('');
	let recoveryCodes = $state<string[]>([]);
	let showSecretKey = $state(false);
	let copiedSecret = $state(false);
	let copiedCodes = $state(false);
	let verifying = $state(false);
	let autoSubmitAllowed = $state(true);
	let continuing = $state(false);
	let errorMessage = $state<string | null>(null);

	let secretCopyTimer: ReturnType<typeof setTimeout> | null = null;
	let codesCopyTimer: ReturnType<typeof setTimeout> | null = null;

	const codeForm = createForm({
		schema: confirmTwoFactorSchema,
		initialInput: {
			code: ''
		}
	});

	async function handleCodeSubmit(output: ConfirmTwoFactorFormValues) {
		await submitVerificationCode(output.code);
	}

	function handleCodeComplete() {
		if (!autoSubmitAllowed || verifying || codeForm.isSubmitting) {
			return;
		}
		autoSubmitAllowed = false;
		submit(codeForm);
	}

	onMount(() => {
		if (auth.user?.two_factor_enabled && !auth.requiresTwoFactorSetup) {
			step = 'complete';
		} else {
			step = 'ready';
		}

		return () => {
			if (secretCopyTimer) {
				clearTimeout(secretCopyTimer);
			}
			if (codesCopyTimer) {
				clearTimeout(codesCopyTimer);
			}
			recoveryCodes = [];
		};
	});

	async function initializeSetup() {
		loadingKind = 'setup';
		showSecretKey = false;
		step = 'loading';
		errorMessage = null;
		try {
			const status = await getConfirmedPasswordStatus();
			if (!status.confirmed) {
				pendingResume = 'start';
				step = 'confirm-password';
				return;
			}
			await beginEnrollment();
		} catch (error) {
			if (isApiError(error) && error.status === 423) {
				pendingResume = 'start';
				step = 'confirm-password';
				return;
			}
			errorMessage = isApiError(error)
				? error.message
				: 'Unable to start two-factor setup. Try again.';
			step = !qrSvg && !secretKey ? 'error' : 'verify';
		}
	}

	async function beginEnrollment() {
		loadingKind = 'setup';
		showSecretKey = false;
		step = 'loading';
		errorMessage = null;
		try {
			await enableTwoFactor();
			const [qr, secret] = await Promise.all([
				getTwoFactorQrCode(),
				getTwoFactorSecretKey()
			]);
			qrSvg = qr.svg;
			secretKey = secret.secretKey;
			autoSubmitAllowed = true;
			reset(codeForm);
			step = 'verify';
		} catch (error) {
			if (isApiError(error) && error.status === 423) {
				pendingResume = 'start';
				step = 'confirm-password';
				return;
			}
			errorMessage = isApiError(error)
				? error.message
				: 'Unable to generate authenticator details. Try again.';
			step = !qrSvg && !secretKey ? 'error' : 'verify';
		}
	}

	async function loadRecoveryCodes() {
		loadingKind = 'recovery';
		step = 'loading';
		errorMessage = null;
		try {
			recoveryCodes = await getTwoFactorRecoveryCodes();
			await auth.refreshUser();
			step = 'recovery';
		} catch (error) {
			if (isApiError(error) && error.status === 423) {
				pendingResume = 'recovery';
				step = 'confirm-password';
				return;
			}
			await auth.refreshUser();
			errorMessage = isApiError(error)
				? error.message
				: 'Unable to load recovery codes.';
			step = 'recovery';
		}
	}

	async function submitVerificationCode(cleanCode: string) {
		autoSubmitAllowed = false;
		verifying = true;
		errorMessage = null;
		setErrors(codeForm, { path: ['code'], errors: null });

		try {
			await confirmTwoFactor({ code: cleanCode });
			reset(codeForm);
			pendingVerificationCode = '';
			await loadRecoveryCodes();
		} catch (error) {
			if (isApiError(error) && error.status === 423) {
				pendingVerificationCode = cleanCode;
				pendingResume = 'confirm';
				step = 'confirm-password';
				return;
			}

			errorMessage = applyApiErrors(codeForm, error, {
				fallbackMessage: 'Unable to verify code. Try again.',
				fields: ['code']
			});
			step = 'verify';
		} finally {
			verifying = false;
		}
	}

	async function handlePasswordConfirmed() {
		if (pendingResume === 'recovery') {
			await loadRecoveryCodes();
		} else if (pendingResume === 'confirm') {
			step = 'verify';
			await submitVerificationCode(pendingVerificationCode);
		} else {
			await beginEnrollment();
		}
	}

	async function copyText(text: string, target: 'secret' | 'codes') {
		if (typeof navigator === 'undefined' || !navigator.clipboard) {
			return;
		}
		try {
			await navigator.clipboard.writeText(text);
			if (target === 'secret') {
				if (secretCopyTimer) {
					clearTimeout(secretCopyTimer);
				}
				copiedSecret = true;
				secretCopyTimer = setTimeout(() => {
					copiedSecret = false;
					secretCopyTimer = null;
				}, 2000);
			} else {
				if (codesCopyTimer) {
					clearTimeout(codesCopyTimer);
				}
				copiedCodes = true;
				codesCopyTimer = setTimeout(() => {
					copiedCodes = false;
					codesCopyTimer = null;
				}, 2000);
			}
		} catch {
			return;
		}
	}

	async function handleContinue() {
		continuing = true;
		errorMessage = null;
		try {
			const refreshed = await auth.refreshUser({ throwOnError: true });
			if (refreshed && !refreshed.requires_two_factor_setup) {
				await goto('/', { replace: true });
				return;
			}
			errorMessage = 'Two-factor setup could not be confirmed yet. Try again.';
		} catch (error) {
			errorMessage = isApiError(error)
				? error.message
				: 'Unable to confirm setup status. Try again.';
		} finally {
			continuing = false;
		}
	}
</script>

<svelte:head>
	<title>Two-factor setup</title>
</svelte:head>

<div class="mx-auto flex w-full max-w-sm flex-col gap-6 py-4">
	<h1 class="text-center text-2xl font-medium tracking-tight text-foreground">
		{#if step === 'recovery'}
			Save recovery codes
		{:else if step === 'complete'}
			Two-factor enabled
		{:else}
			Set up two-factor authentication
		{/if}
	</h1>

	{#if errorMessage}
		<Alert variant="destructive">
			<AlertDescription>{errorMessage}</AlertDescription>
		</Alert>
	{/if}

	{#if step === 'ready'}
		<p class="text-center text-sm text-muted-foreground">
			Use an authenticator app to generate verification codes when you sign in.
		</p>
		<Button type="button" class="w-full" onclick={initializeSetup}>Start setup</Button>
	{:else if step === 'loading'}
		<div class="flex flex-col items-center gap-6" role="status" aria-busy="true">
			<span class="sr-only">Loading two-factor setup</span>
			{#if loadingKind === 'recovery'}
				<div class="flex w-full flex-col items-center gap-2">
					<Skeleton class="h-4 w-full" />
					<Skeleton class="h-4 w-4/5" />
				</div>
				<div class="grid w-full grid-cols-1 gap-x-4 gap-y-2 rounded-xl bg-muted/50 p-4 sm:grid-cols-2">
					{#each [0, 1, 2, 3, 4, 5, 6, 7] as idx (idx)}
						<Skeleton class="h-4 w-28" />
					{/each}
				</div>
				<div class="flex w-full flex-col gap-2">
					<Skeleton class="h-9 w-full rounded-4xl" />
					<Skeleton class="h-9 w-full rounded-4xl" />
				</div>
			{:else}
				<Skeleton class="h-4 w-64 max-w-full" />
				<Skeleton class="size-44 rounded-xl" />
				<Skeleton class="h-4 w-36" />
				<div class="flex flex-col items-center gap-3">
					<Skeleton class="h-4 w-32" />
					<div class="flex items-center gap-2">
						<Skeleton class="h-10 w-28 rounded-4xl" />
						<Skeleton class="h-1 w-3 rounded-full" />
						<Skeleton class="h-10 w-28 rounded-4xl" />
					</div>
				</div>
				<Skeleton class="h-9 w-full rounded-4xl" />
			{/if}
		</div>
	{:else if step === 'error'}
		<Button type="button" class="w-full" onclick={initializeSetup}>Try again</Button>
	{:else if step === 'confirm-password'}
		<PasswordConfirmPanel onConfirmed={handlePasswordConfirmed} />
	{:else if step === 'verify'}
		{#if qrSvg}
			<div class="flex flex-col items-center gap-4">
				<p class="text-center text-sm text-muted-foreground">
					Scan this QR code with your authenticator app.
				</p>
				<div class="rounded-xl bg-white p-3 ring-1 ring-foreground/10">
					<img
						src={`data:image/svg+xml;utf8,${encodeURIComponent(qrSvg)}`}
						alt="Two-factor authentication QR code"
						class="size-44"
					/>
				</div>
				{#if secretKey}
					{#if !showSecretKey}
						<button
							type="button"
							class="cursor-pointer text-xs text-muted-foreground underline-offset-4 transition-colors duration-150 hover:text-foreground hover:underline"
							onclick={() => (showSecretKey = true)}
						>
							Enter setup key manually
						</button>
					{:else}
						<div class="flex w-full flex-col items-center gap-2 rounded-xl bg-muted/50 px-3 py-3">
							<code class="font-mono text-xs text-foreground break-all">
								{secretKey}
							</code>
							<div class="flex items-center gap-3">
								<Button
									type="button"
									variant="outline"
									size="xs"
									onclick={() => copyText(secretKey, 'secret')}
								>
									{copiedSecret ? 'Copied' : 'Copy key'}
								</Button>
								<button
									type="button"
									class="cursor-pointer text-xs text-muted-foreground underline-offset-4 transition-colors duration-150 hover:text-foreground hover:underline"
									onclick={() => (showSecretKey = false)}
								>
									Hide key
								</button>
							</div>
						</div>
					{/if}
				{/if}
			</div>
		{:else if secretKey}
			<div class="flex flex-col items-center gap-2">
				{#if !showSecretKey}
					<button
						type="button"
						class="cursor-pointer text-xs text-muted-foreground underline-offset-4 transition-colors duration-150 hover:text-foreground hover:underline"
						onclick={() => (showSecretKey = true)}
					>
						Enter setup key manually
					</button>
				{:else}
					<div class="flex w-full flex-col items-center gap-2 rounded-xl bg-muted/50 px-3 py-3">
						<code class="font-mono text-xs text-foreground break-all">
							{secretKey}
						</code>
						<div class="flex items-center gap-3">
							<Button
								type="button"
								variant="outline"
								size="xs"
								onclick={() => copyText(secretKey, 'secret')}
							>
								{copiedSecret ? 'Copied' : 'Copy key'}
							</Button>
							<button
								type="button"
								class="cursor-pointer text-xs text-muted-foreground underline-offset-4 transition-colors duration-150 hover:text-foreground hover:underline"
								onclick={() => (showSecretKey = false)}
							>
								Hide key
							</button>
						</div>
					</div>
				{/if}
			</div>
		{/if}

		<Form of={codeForm} onsubmit={handleCodeSubmit} class="flex flex-col gap-6">
			<Field of={codeForm} path={['code']}>
				{#snippet children(field)}
					<div class="flex flex-col items-center gap-3">
						<Label for="setup-two-factor-code" class="font-normal text-muted-foreground">
							Authentication code
						</Label>
						<TwoFactorCodeInput
							id="setup-two-factor-code"
							fieldProps={field.props}
							value={field.input ?? ''}
							onValueChange={(value) => field.onInput(value)}
							onComplete={handleCodeComplete}
							invalid={!!field.errors}
							describedBy={field.errors ? 'setup-two-factor-code-error' : undefined}
							disabled={verifying || codeForm.isSubmitting}
						/>
						{#if field.errors}
							<p id="setup-two-factor-code-error" class="text-center text-xs font-medium text-destructive">
								{field.errors[0]}
							</p>
						{/if}
					</div>
				{/snippet}
			</Field>

			<Button type="submit" class="w-full" disabled={verifying || codeForm.isSubmitting}>
				{verifying || codeForm.isSubmitting ? 'Verifying...' : 'Verify and enable'}
			</Button>
		</Form>
	{:else if step === 'recovery'}
		<p class="text-center text-sm text-muted-foreground">
			Store these recovery codes in a safe place. Each code can be used once if you lose access to your authenticator app.
		</p>

		{#if recoveryCodes.length > 0}
			<div class="grid grid-cols-1 gap-x-4 gap-y-2 rounded-xl bg-muted/50 p-4 font-mono text-xs sm:grid-cols-2">
				{#each recoveryCodes as recoveryCode (recoveryCode)}
					<span>{recoveryCode}</span>
				{/each}
			</div>
		{/if}

		<div class="flex flex-col gap-2">
			<Button type="button" class="w-full" disabled={continuing} onclick={handleContinue}>
				{continuing ? 'Continuing...' : 'Continue to app'}
			</Button>
			{#if recoveryCodes.length > 0}
				<Button
					type="button"
					variant="outline"
					class="w-full"
					onclick={() => copyText(recoveryCodes.join('\n'), 'codes')}
				>
					{copiedCodes ? 'Copied' : 'Copy codes'}
				</Button>
			{/if}
		</div>
	{:else}
		<p class="text-center text-sm text-muted-foreground">
			Two-factor authentication is already active on your account.
		</p>
		<Button href="/" class="w-full">Continue to app</Button>
	{/if}
</div>
