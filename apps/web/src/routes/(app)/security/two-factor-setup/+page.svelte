<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import {
		confirmTwoFactor,
		enableTwoFactor,
		getConfirmedPasswordStatus,
		getTwoFactorQrCode,
		getTwoFactorRecoveryCodes,
		getTwoFactorSecretKey
	} from '#lib/api/auth.js';
	import { getFieldError, isApiError } from '#lib/api/client.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import type { ValidationErrors } from '#lib/types/auth.js';
	import PasswordConfirmPanel from '#lib/components/security/PasswordConfirmPanel.svelte';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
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
	let pendingResume = $state<'start' | 'confirm' | 'recovery'>('start');
	let pendingVerificationCode = $state('');
	let qrSvg = $state('');
	let secretKey = $state('');
	let code = $state('');
	let recoveryCodes = $state<string[]>([]);
	let copiedSecret = $state(false);
	let copiedCodes = $state(false);
	let submitting = $state(false);
	let continuing = $state(false);
	let errorMessage = $state<string | null>(null);
	let fieldErrors = $state<ValidationErrors>({});

	let secretCopyTimer: ReturnType<typeof setTimeout> | null = null;
	let codesCopyTimer: ReturnType<typeof setTimeout> | null = null;

	const codeError = $derived(getFieldError(fieldErrors, 'code'));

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
		submitting = true;
		errorMessage = null;
		fieldErrors = {};

		try {
			await confirmTwoFactor({ code: cleanCode });
			code = '';
			pendingVerificationCode = '';
			await loadRecoveryCodes();
		} catch (error) {
			if (isApiError(error)) {
				if (error.status === 423) {
					pendingVerificationCode = cleanCode;
					pendingResume = 'confirm';
					step = 'confirm-password';
					return;
				}
				fieldErrors = error.errors;
				const hasVisibleFieldError = Boolean(getFieldError(error.errors, 'code'));
				if (!hasVisibleFieldError || error.status !== 422) {
					errorMessage = error.message;
				}
				step = 'verify';
			} else {
				errorMessage = 'Unable to verify code. Try again.';
				step = 'verify';
			}
		} finally {
			submitting = false;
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

	async function handleVerifyCode(event: SubmitEvent) {
		event.preventDefault();
		await submitVerificationCode(code.replace(/\s+/g, ''));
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

<div class="mx-auto max-w-lg space-y-6">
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
		<CardContent class="space-y-6">
			{#if errorMessage}
				<Alert variant="destructive">
					<AlertDescription>{errorMessage}</AlertDescription>
				</Alert>
			{/if}

			{#if step === 'ready'}
				<p class="text-sm text-muted-foreground">
					Use an authenticator app to generate verification codes when you sign in.
				</p>
				<Button type="button" onclick={initializeSetup}>Start setup</Button>
			{:else if step === 'loading'}
				<div class="space-y-4">
					<Skeleton class="h-40 w-40" />
					<Skeleton class="h-9 w-full" />
					<Skeleton class="h-9 w-36" />
				</div>
			{:else if step === 'error'}
				<Button type="button" onclick={initializeSetup}>Try again</Button>
			{:else if step === 'confirm-password'}
				<PasswordConfirmPanel onConfirmed={handlePasswordConfirmed} />
			{:else if step === 'verify'}
				{#if qrSvg}
					<div class="space-y-4">
						<p class="text-sm text-muted-foreground">
							Scan this QR code with your authenticator app, or enter the setup key.
						</p>
						<div class="inline-block rounded-xl border border-border bg-white p-4">
							<img
								src={`data:image/svg+xml;utf8,${encodeURIComponent(qrSvg)}`}
								alt="Two-factor authentication QR code"
								class="size-48"
							/>
						</div>
					</div>
				{/if}

				{#if secretKey}
					<div class="space-y-2">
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

				<form class="space-y-4" onsubmit={handleVerifyCode} novalidate>
					<div class="space-y-2">
						<Label for="setup-totp">Authentication code</Label>
						<Input
							id="setup-totp"
							name="code"
							type="text"
							inputmode="numeric"
							autocomplete="one-time-code"
							maxlength={12}
							required
							aria-invalid={Boolean(codeError)}
							aria-describedby={codeError ? 'setup-totp-error' : undefined}
							bind:value={code}
						/>
						{#if codeError}
							<p id="setup-totp-error" class="text-xs text-destructive">{codeError}</p>
						{/if}
					</div>

					<Button type="submit" disabled={submitting}>
						{submitting ? 'Verifying...' : 'Verify and enable'}
					</Button>
				</form>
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
				<Button href="/">Continue to app</Button>
			{/if}
		</CardContent>
	</Card>
</div>
