<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { resetPassword } from '#lib/api/auth.js';
	import { getFieldError, isApiError } from '#lib/api/client.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import type { ValidationErrors } from '#lib/types/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import { Skeleton } from '#lib/components/ui/skeleton/index.js';

	let token = $state('');
	let email = $state('');
	let paramsCaptured = $state(false);
	let password = $state('');
	let passwordConfirmation = $state('');
	let submitting = $state(false);
	let formError = $state<string | null>(null);
	let fieldErrors = $state<ValidationErrors>({});

	onMount(() => {
		if (!paramsCaptured) {
			token = page.url.searchParams.get('token') ?? '';
			const initialEmail = page.url.searchParams.get('email') ?? '';
			if (initialEmail) {
				email = initialEmail;
			}
			paramsCaptured = true;
			void goto(page.url.pathname, { state: {}, shallow: true, replace: true });
		}
	});

	const emailError = $derived(getFieldError(fieldErrors, 'email'));
	const passwordError = $derived(getFieldError(fieldErrors, 'password'));
	const confirmationError = $derived(getFieldError(fieldErrors, 'password_confirmation'));
	const tokenError = $derived(getFieldError(fieldErrors, 'token'));

	async function handleSubmit(event: SubmitEvent) {
		event.preventDefault();
		submitting = true;
		formError = null;
		fieldErrors = {};

		try {
			await resetPassword({
				token,
				email: email.trim(),
				password,
				password_confirmation: passwordConfirmation
			});
			auth.setLoginNotice('password_reset');
			await goto('/login', { replace: true });
		} catch (error) {
			if (isApiError(error)) {
				fieldErrors = error.errors;
				const hasFieldErrors = Object.keys(error.errors).length > 0;
				if (!hasFieldErrors || error.status !== 422 || tokenError) {
					formError = error.message;
				}
			} else {
				formError = 'Unable to reset password. Try again.';
			}
		} finally {
			submitting = false;
		}
	}
</script>

<svelte:head>
	<title>Reset password</title>
</svelte:head>

<Card>
	<CardHeader>
		<CardTitle>
			<h1 class="text-lg font-medium">Reset password</h1>
		</CardTitle>
	</CardHeader>
	<CardContent class="space-y-4">
		{#if !paramsCaptured}
			<div class="space-y-4">
				<Skeleton class="h-9 w-full" />
				<Skeleton class="h-9 w-full" />
				<Skeleton class="h-9 w-full" />
			</div>
		{:else if !token}
			<Alert variant="destructive">
				<AlertDescription>
					This password reset link is invalid or incomplete. Request a new link to continue.
				</AlertDescription>
			</Alert>
			<div class="flex flex-col gap-2">
				<Button href="/forgot-password" class="w-full">Request reset link</Button>
				<a
					href="/login"
					class="text-center text-sm text-muted-foreground underline-offset-4 transition-colors duration-150 hover:text-foreground hover:underline"
				>
					Back to sign in
				</a>
			</div>
		{:else}
			{#if formError || tokenError}
				<Alert variant="destructive">
					<AlertDescription>{tokenError || formError}</AlertDescription>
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
						aria-describedby={emailError ? 'reset-email-error' : undefined}
						bind:value={email}
					/>
					{#if emailError}
						<p id="reset-email-error" class="text-xs text-destructive">{emailError}</p>
					{/if}
				</div>

				<div class="space-y-2">
					<Label for="password">New password</Label>
					<Input
						id="password"
						name="password"
						type="password"
						autocomplete="new-password"
						required
						aria-invalid={Boolean(passwordError)}
						aria-describedby={passwordError ? 'reset-password-hint reset-password-error' : 'reset-password-hint'}
						bind:value={password}
					/>
					<p id="reset-password-hint" class="text-xs text-muted-foreground">
						At least 12 characters, with upper and lower case letters and a number.
					</p>
					{#if passwordError}
						<p id="reset-password-error" class="text-xs text-destructive">{passwordError}</p>
					{/if}
				</div>

				<div class="space-y-2">
					<Label for="password_confirmation">Confirm password</Label>
					<Input
						id="password_confirmation"
						name="password_confirmation"
						type="password"
						autocomplete="new-password"
						required
						aria-invalid={Boolean(confirmationError)}
						aria-describedby={confirmationError ? 'reset-confirmation-error' : undefined}
						bind:value={passwordConfirmation}
					/>
					{#if confirmationError}
						<p id="reset-confirmation-error" class="text-xs text-destructive">{confirmationError}</p>
					{/if}
				</div>

				<Button type="submit" class="w-full" disabled={submitting}>
					{submitting ? 'Resetting...' : 'Reset password'}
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
		{/if}
	</CardContent>
</Card>
