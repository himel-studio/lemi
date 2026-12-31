<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { createForm, Field, Form, reset, setErrors } from '@formisch/svelte';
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
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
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
	let copiedSecret = $state(false);
	let copiedCodes = $state(false);
	let verifying = $state(false);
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

<div class="mx-auto flex max-w-lg flex-col gap-6">
	<h1 class="text-2xl font-medium tracking-tight text-foreground">Set up two-factor authentication</h1>

	<Card>
		<CardHeader>
			<CardTitle>
				{#if step === 'recovery'}
					Save recovery codes
				{:else if step === 'complete'}
					Two-factor enabled
				{:else}
					Authenticator app
				{/if}
			</CardTitle>
		</CardHeader>
		<CardContent class="flex flex-col gap-6">
			{#if errorMessage}
				<Alert variant="destructive">
					<AlertDescription>{errorMessage}</AlertDescription>
				</Alert>
			{/if}

			{#if step === 'ready'}
				<p class="text-sm text-muted-foreground">
					Use an authenticator app to generate verification codes when you sign in.
				</p>
				<div>
					<Button type="button" onclick={initializeSetup}>Start setup</Button>
				</div>
			{:else if step === 'loading'}
				<div class="flex flex-col gap-6" role="status" aria-busy="true">
					<span class="sr-only">Loading two-factor setup</span>
					{#if loadingKind === 'recovery'}
						<div class="flex flex-col gap-2">
							<Skeleton class="h-4 w-full" />
							<Skeleton class="h-4 w-4/5" />
						</div>
						<div class="grid grid-cols-1 gap-2 rounded-xl bg-muted/50 p-4 sm:grid-cols-2">
							{#each [0, 1, 2, 3, 4, 5, 6, 7] as idx (idx)}
								<Skeleton class="h-4 w-28" />
							{/each}
						</div>
						<div class="flex flex-wrap items-center gap-2">
							<Skeleton class="h-9 w-28 rounded-4xl" />
							<Skeleton class="h-9 w-36 rounded-4xl" />
						</div>
					{:else}
						<div class="flex flex-col gap-4">
							<Skeleton class="h-4 w-72 max-w-full" />
							<div class="inline-block w-fit rounded-xl border border-border p-4">
								<Skeleton class="size-48 rounded-lg" />
							</div>
						</div>
						<div class="flex flex-col gap-2">
							<Skeleton class="h-4 w-20" />
							<div class="flex flex-wrap items-center gap-2">
								<Skeleton class="h-8 w-52 rounded-lg" />
								<Skeleton class="h-8 w-20 rounded-4xl" />
							</div>
						</div>
						<div class="flex flex-col gap-2">
							<Skeleton class="h-4 w-36" />
							<div class="flex items-center gap-2">
								<Skeleton class="h-9 w-28 rounded-4xl" />
								<Skeleton class="h-1 w-3 rounded-full" />
								<Skeleton class="h-9 w-28 rounded-4xl" />
							</div>
						</div>
						<Skeleton class="h-9 w-36 rounded-4xl" />
					{/if}
				</div>
			{:else if step === 'error'}
				<div>
					<Button type="button" onclick={initializeSetup}>Try again</Button>
				</div>
			{:else if step === 'confirm-password'}
				<PasswordConfirmPanel onConfirmed={handlePasswordConfirmed} />
			{:else if step === 'verify'}
				{#if qrSvg}
					<div class="flex flex-col gap-4">
						<p class="text-sm text-muted-foreground">
							Scan this QR code with your authenticator app, or enter the setup key.
						</p>
						<div class="inline-block w-fit rounded-xl border border-border bg-white p-4">
							<img
								src={`data:image/svg+xml;utf8,${encodeURIComponent(qrSvg)}`}
								alt="Two-factor authentication QR code"
								class="size-48"
							/>
						</div>
					</div>
				{/if}

				{#if secretKey}
					<div class="flex flex-col gap-2">
						<p class="text-sm font-medium text-foreground">Setup key</p>
						<div class="flex flex-wrap items-center gap-2">
							<code class="rounded-lg bg-muted px-3 py-1.5 font-mono text-sm text-foreground break-all">
								{secretKey}
							</code>
							<Button
								type="button"
								variant="outline"
								size="sm"
								onclick={() => copyText(secretKey, 'secret')}
							>
								{copiedSecret ? 'Copied' : 'Copy key'}
							</Button>
						</div>
					</div>
				{/if}

				<Form of={codeForm} onsubmit={handleCodeSubmit} class="flex flex-col gap-4">
					<Field of={codeForm} path={['code']}>
						{#snippet children(field)}
							<div class="flex flex-col gap-2">
								<Label for="setup-two-factor-code">Authentication code</Label>
								<TwoFactorCodeInput
									id="setup-two-factor-code"
									fieldProps={field.props}
									value={field.input ?? ''}
									onValueChange={(value) => field.onInput(value)}
									invalid={!!field.errors}
									describedBy={field.errors ? 'setup-two-factor-code-error' : undefined}
									disabled={verifying || codeForm.isSubmitting}
								/>
								{#if field.errors}
									<p id="setup-two-factor-code-error" class="text-xs font-medium text-destructive">
										{field.errors[0]}
									</p>
								{/if}
							</div>
						{/snippet}
					</Field>

					<div>
						<Button type="submit" disabled={verifying || codeForm.isSubmitting}>
							{verifying || codeForm.isSubmitting ? 'Verifying...' : 'Verify and enable'}
						</Button>
					</div>
				</Form>
			{:else if step === 'recovery'}
				<p class="text-sm text-muted-foreground">
					Store these recovery codes in a safe place. Each code can be used once if you lose access to your authenticator app.
				</p>

				{#if recoveryCodes.length > 0}
					<div class="grid grid-cols-1 gap-2 rounded-xl bg-muted/50 p-4 font-mono text-sm sm:grid-cols-2">
						{#each recoveryCodes as recoveryCode (recoveryCode)}
							<span>{recoveryCode}</span>
						{/each}
					</div>
				{/if}

				<div class="flex flex-wrap items-center gap-2">
					{#if recoveryCodes.length > 0}
						<Button
							type="button"
							variant="outline"
							onclick={() => copyText(recoveryCodes.join('\n'), 'codes')}
						>
							{copiedCodes ? 'Copied' : 'Copy codes'}
						</Button>
					{/if}
					<Button type="button" disabled={continuing} onclick={handleContinue}>
						{continuing ? 'Continuing...' : 'Continue to app'}
					</Button>
				</div>
			{:else}
				<p class="text-sm text-muted-foreground">
					Two-factor authentication is already active on your account.
				</p>
				<div>
					<Button href="/">Continue to app</Button>
				</div>
			{/if}
		</CardContent>
	</Card>
</div>
