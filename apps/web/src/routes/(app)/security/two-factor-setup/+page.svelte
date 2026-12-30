<script lang="ts">
	import { onMount } from 'svelte';
	import { fromAction } from 'svelte/attachments';
	import { goto } from '$app/navigation';
	import { defaults, superForm, type SuperValidated } from 'sveltekit-superforms';
	import { zod4Client } from 'sveltekit-superforms/adapters';
	import {
		confirmTwoFactor,
		enableTwoFactor,
		getConfirmedPasswordStatus,
		getTwoFactorQrCode,
		getTwoFactorRecoveryCodes,
		getTwoFactorSecretKey
	} from '#lib/api/auth.js';
	import { isApiError } from '#lib/api/client.js';
	import { applyApiErrors, applyApiErrorsToSuperForm } from '#lib/forms/api-errors.js';
	import { confirmTwoFactorSchema, type ConfirmTwoFactorFormValues } from '#lib/schemas/auth.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import PasswordConfirmPanel from '#lib/components/security/PasswordConfirmPanel.svelte';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import * as Form from '#lib/components/ui/form/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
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
	let recoveryCodes = $state<string[]>([]);
	let copiedSecret = $state(false);
	let copiedCodes = $state(false);
	let verifying = $state(false);
	let continuing = $state(false);
	let errorMessage = $state<string | null>(null);

	let secretCopyTimer: ReturnType<typeof setTimeout> | null = null;
	let codesCopyTimer: ReturnType<typeof setTimeout> | null = null;

	const form = superForm(
		defaults(
			{
				code: ''
			},
			zod4Client(confirmTwoFactorSchema)
		),
		{
			id: 'two-factor-setup-verify-form',
			SPA: true,
			validators: zod4Client(confirmTwoFactorSchema),
			resetForm: false,
			onUpdate: async ({ form: updatedForm }) => {
				errorMessage = null;
				if (!updatedForm.valid) {
					return;
				}

				await submitVerificationCode(updatedForm.data.code.replace(/\s+/g, ''), updatedForm);
			}
		}
	);

	const { form: formData, enhance, submitting } = form;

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
			form.reset();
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

	async function submitVerificationCode(
		cleanCode: string,
		updatedForm?: SuperValidated<ConfirmTwoFactorFormValues>
	) {
		verifying = true;
		errorMessage = null;
		if (!updatedForm) {
			form.errors.clear();
		}

		try {
			await confirmTwoFactor({ code: cleanCode });
			form.reset();
			pendingVerificationCode = '';
			await loadRecoveryCodes();
		} catch (error) {
			if (isApiError(error) && error.status === 423) {
				pendingVerificationCode = cleanCode;
				pendingResume = 'confirm';
				step = 'confirm-password';
				return;
			}

			if (updatedForm) {
				errorMessage = applyApiErrors(updatedForm, error, {
					fallbackMessage: 'Unable to verify code. Try again.'
				});
			} else {
				errorMessage = applyApiErrorsToSuperForm(form, error, {
					fallbackMessage: 'Unable to verify code. Try again.',
					fields: ['code']
				});
			}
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
				<div class="flex flex-col gap-4">
					<Skeleton class="size-40" />
					<Skeleton class="h-9 w-full" />
					<Skeleton class="h-9 w-36" />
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

				<form method="POST" class="flex flex-col gap-4" {@attach fromAction(enhance)} novalidate>
					<Form.Field {form} name="code">
						<Form.Control>
							{#snippet children({ props })}
								<Form.Label>Authentication code</Form.Label>
								<Input
									{...props}
									type="text"
									inputmode="numeric"
									autocomplete="one-time-code"
									maxlength={12}
									bind:value={$formData.code}
								/>
							{/snippet}
						</Form.Control>
						<Form.FieldErrors />
					</Form.Field>

					<div>
						<Form.Button disabled={verifying || $submitting}>
							{verifying || $submitting ? 'Verifying...' : 'Verify and enable'}
						</Form.Button>
					</div>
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
				<div>
					<Button href="/">Continue to app</Button>
				</div>
			{/if}
		</CardContent>
	</Card>
</div>
