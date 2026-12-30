<script lang="ts">
	import { forgotPassword } from '#lib/api/auth.js';
	import { getFieldError, isApiError } from '#lib/api/client.js';
	import type { ValidationErrors } from '#lib/types/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';

	let email = $state('');
	let submitting = $state(false);
	let confirmationMessage = $state<string | null>(null);
	let formError = $state<string | null>(null);
	let fieldErrors = $state<ValidationErrors>({});

	const emailError = $derived(getFieldError(fieldErrors, 'email'));

	async function handleSubmit(event: SubmitEvent) {
		event.preventDefault();
		submitting = true;
		confirmationMessage = null;
		formError = null;
		fieldErrors = {};

		try {
			const response = await forgotPassword({ email: email.trim() });
			confirmationMessage =
				response?.message || 'If an account matches that email, a reset link has been sent.';
		} catch (error) {
			if (isApiError(error)) {
				fieldErrors = error.errors;
				const hasFieldErrors = Object.keys(error.errors).length > 0;
				if (!hasFieldErrors || error.status !== 422) {
					formError = error.message;
				}
			} else {
				formError = 'Unable to send reset link. Try again.';
			}
		} finally {
			submitting = false;
		}
	}
</script>

<svelte:head>
	<title>Forgot password</title>
</svelte:head>

<Card>
	<CardHeader>
		<CardTitle>
			<h1 class="text-lg font-medium">Forgot password</h1>
		</CardTitle>
	</CardHeader>
	<CardContent class="space-y-4">
		{#if confirmationMessage}
			<Alert>
				<AlertDescription>{confirmationMessage}</AlertDescription>
			</Alert>
		{/if}

		{#if formError}
			<Alert variant="destructive">
				<AlertDescription>{formError}</AlertDescription>
			</Alert>
		{/if}

		<form class="space-y-4" onsubmit={handleSubmit} novalidate>
			<div class="space-y-2">
				<Label for="email">Email</Label>
				<Input
					id="email"
					name="email"
					type="email"
					autocomplete="email"
					required
					aria-invalid={Boolean(emailError)}
					aria-describedby={emailError ? 'forgot-email-error' : undefined}
					bind:value={email}
				/>
				{#if emailError}
					<p id="forgot-email-error" class="text-xs text-destructive">{emailError}</p>
				{/if}
			</div>

			<Button type="submit" class="w-full" disabled={submitting}>
				{submitting ? 'Sending...' : 'Send reset link'}
			</Button>
		</form>

		<div class="pt-2 text-center">
			<a
				href="/login"
				class="text-sm text-muted-foreground underline-offset-4 transition-colors duration-150 hover:text-foreground hover:underline"
			>
				Back to sign in
			</a>
		</div>
	</CardContent>
</Card>
