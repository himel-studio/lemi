<script lang="ts">
	import { createForm, Field, Form, reset, submit } from '@formisch/svelte';
	import { applyApiErrors } from '#lib/forms/api-errors.js';
	import {
		twoFactorCodeSchema,
		twoFactorRecoverySchema,
		type TwoFactorCodeFormValues,
		type TwoFactorRecoveryFormValues
	} from '#lib/schemas/auth.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import TwoFactorCodeInput from '#lib/components/security/two-factor-code-input.svelte';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';

	let useRecoveryCode = $state(false);
	let autoSubmitAllowed = $state(true);
	let formError = $state<string | null>(null);

	const codeForm = createForm({
		schema: twoFactorCodeSchema,
		initialInput: {
			code: ''
		}
	});

	const recoveryForm = createForm({
		schema: twoFactorRecoverySchema,
		initialInput: {
			recovery_code: ''
		}
	});

	async function handleCodeSubmit(output: TwoFactorCodeFormValues) {
		autoSubmitAllowed = false;
		formError = null;
		try {
			await auth.verifyTwoFactor({ code: output.code });
		} catch (error) {
			formError = applyApiErrors(codeForm, error, {
				fallbackMessage: 'Unable to verify code. Try again.',
				fields: ['code']
			});
		}
	}

	function handleCodeComplete() {
		if (!autoSubmitAllowed || codeForm.isSubmitting) {
			return;
		}
		autoSubmitAllowed = false;
		submit(codeForm);
	}

	async function handleRecoverySubmit(output: TwoFactorRecoveryFormValues) {
		formError = null;
		try {
			await auth.verifyTwoFactor({ recovery_code: output.recovery_code });
		} catch (error) {
			formError = applyApiErrors(recoveryForm, error, {
				fallbackMessage: 'Unable to verify code. Try again.',
				fields: ['recovery_code']
			});
		}
	}

	function toggleMode() {
		useRecoveryCode = !useRecoveryCode;
		reset(codeForm);
		reset(recoveryForm);
		formError = null;
	}
</script>

<svelte:head>
	<title>Two-factor verification</title>
</svelte:head>

<div class="mx-auto flex w-full max-w-xs flex-col gap-6">
	<h1 class="text-center text-lg font-medium tracking-tight text-foreground">
		Two-factor verification
	</h1>

	<div class="flex flex-col gap-4">
		{#if formError}
			<Alert variant="destructive">
				<AlertDescription>{formError}</AlertDescription>
			</Alert>
		{/if}

		{#if useRecoveryCode}
			<Form of={recoveryForm} onsubmit={handleRecoverySubmit} class="flex flex-col gap-6">
				<Field of={recoveryForm} path={['recovery_code']}>
					{#snippet children(field)}
						<div class="flex flex-col gap-2">
							<Label for="two-factor-recovery-code" class="font-normal text-muted-foreground">
								Recovery code
							</Label>
							<Input
								{...field.props}
								id="two-factor-recovery-code"
								type="text"
								autocomplete="one-time-code"
								value={field.input ?? ''}
								aria-invalid={!!field.errors}
								aria-describedby={field.errors ? 'two-factor-recovery-code-error' : undefined}
							/>
							{#if field.errors}
								<p id="two-factor-recovery-code-error" class="text-xs font-medium text-destructive">
									{field.errors[0]}
								</p>
							{/if}
						</div>
					{/snippet}
				</Field>

				<Button type="submit" class="w-full" disabled={recoveryForm.isSubmitting}>
					{recoveryForm.isSubmitting ? 'Verifying...' : 'Verify'}
				</Button>
			</Form>
		{:else}
			<Form of={codeForm} onsubmit={handleCodeSubmit} class="flex flex-col gap-6">
				<Field of={codeForm} path={['code']}>
					{#snippet children(field)}
						<div class="flex flex-col items-center gap-3">
							<Label for="two-factor-code" class="font-normal text-muted-foreground">
								Authentication code
							</Label>
							<TwoFactorCodeInput
								id="two-factor-code"
								fieldProps={field.props}
								value={field.input ?? ''}
								onValueChange={(value) => field.onInput(value)}
								onComplete={handleCodeComplete}
								invalid={!!field.errors}
								describedBy={field.errors ? 'two-factor-code-error' : undefined}
								disabled={codeForm.isSubmitting}
							/>
							{#if field.errors}
								<p id="two-factor-code-error" class="text-center text-xs font-medium text-destructive">
									{field.errors[0]}
								</p>
							{/if}
						</div>
					{/snippet}
				</Field>

				<Button type="submit" class="w-full" disabled={codeForm.isSubmitting}>
					{codeForm.isSubmitting ? 'Verifying...' : 'Verify'}
				</Button>
			</Form>
		{/if}

		<div class="flex items-center justify-center gap-6 pt-2 text-sm text-muted-foreground">
			<button
				type="button"
				class="cursor-pointer underline-offset-4 transition-colors duration-150 hover:text-foreground hover:underline"
				onclick={toggleMode}
			>
				{useRecoveryCode ? 'Use authentication code' : 'Use recovery code'}
			</button>
			<a
				href="/login"
				class="underline-offset-4 transition-colors duration-150 hover:text-foreground hover:underline"
			>
				Back to sign in
			</a>
		</div>
	</div>
</div>
