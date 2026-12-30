<script lang="ts">
	import { getFieldError, isApiError } from '#lib/api/client.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import type { ValidationErrors } from '#lib/types/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';

	let useRecoveryCode = $state(false);
	let code = $state('');
	let recoveryCode = $state('');
	let submitting = $state(false);
	let formError = $state<string | null>(null);
	let fieldErrors = $state<ValidationErrors>({});

	const codeError = $derived(getFieldError(fieldErrors, 'code'));
	const recoveryError = $derived(getFieldError(fieldErrors, 'recovery_code'));

	function toggleMode() {
		useRecoveryCode = !useRecoveryCode;
		code = '';
		recoveryCode = '';
		formError = null;
		fieldErrors = {};
	}

	async function handleSubmit(event: SubmitEvent) {
		event.preventDefault();
		submitting = true;
		formError = null;
		fieldErrors = {};

		try {
			const payload = useRecoveryCode
				? { recovery_code: recoveryCode.trim() }
				: { code: code.replace(/\s+/g, '') };

			await auth.verifyTwoFactor(payload);
		} catch (error) {
			if (isApiError(error)) {
				fieldErrors = error.errors;
				const visibleError = useRecoveryCode
					? getFieldError(error.errors, 'recovery_code')
					: getFieldError(error.errors, 'code');
				if (!visibleError || error.status !== 422) {
					formError = error.message;
				}
			} else {
				formError = 'Unable to verify code. Try again.';
			}
		} finally {
			submitting = false;
		}
	}
</script>

<svelte:head>
	<title>Two-factor verification</title>
</svelte:head>

<Card>
	<CardHeader>
		<CardTitle>
			<h1 class="text-lg font-medium">Two-factor verification</h1>
		</CardTitle>
	</CardHeader>
	<CardContent class="space-y-4">
		{#if formError}
			<Alert variant="destructive">
				<AlertDescription>{formError}</AlertDescription>
			</Alert>
		{/if}

		<form class="space-y-4" onsubmit={handleSubmit} novalidate>
			{#if useRecoveryCode}
				<div class="space-y-2">
					<Label for="recovery-code">Recovery code</Label>
					<Input
						id="recovery-code"
						name="recovery_code"
						type="text"
						autocomplete="one-time-code"
						required
						aria-invalid={Boolean(recoveryError)}
						aria-describedby={recoveryError ? 'recovery-code-error' : undefined}
						bind:value={recoveryCode}
					/>
					{#if recoveryError}
						<p id="recovery-code-error" class="text-xs text-destructive">{recoveryError}</p>
					{/if}
				</div>
			{:else}
				<div class="space-y-2">
					<Label for="totp-code">Authentication code</Label>
					<Input
						id="totp-code"
						name="code"
						type="text"
						inputmode="numeric"
						autocomplete="one-time-code"
						maxlength={12}
						required
						aria-invalid={Boolean(codeError)}
						aria-describedby={codeError ? 'totp-code-error' : undefined}
						bind:value={code}
					/>
					{#if codeError}
						<p id="totp-code-error" class="text-xs text-destructive">{codeError}</p>
					{/if}
				</div>
			{/if}

			<Button type="submit" class="w-full" disabled={submitting}>
				{submitting ? 'Verifying...' : 'Verify'}
			</Button>
		</form>

		<div class="flex flex-col gap-2 pt-2">
			<Button type="button" variant="outline" class="w-full" onclick={toggleMode}>
				{useRecoveryCode ? 'Use authentication code' : 'Use recovery code'}
			</Button>
			<a
				href="/login"
				class="text-center text-sm text-muted-foreground underline-offset-4 transition-colors duration-150 hover:text-foreground hover:underline"
			>
				Back to sign in
			</a>
		</div>
	</CardContent>
</Card>
