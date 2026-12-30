<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { getFieldError, isApiError } from '#lib/api/client.js';
	import { auth, type LoginNotice } from '#lib/stores/auth.svelte.js';
	import type { ValidationErrors } from '#lib/types/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import { Input, PasswordInput } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import { Switch } from '#lib/components/ui/switch/index.js';

	let email = $state('');
	let password = $state('');
	let remember = $state(false);
	let submitting = $state(false);
	let formError = $state<string | null>(null);
	let fieldErrors = $state<ValidationErrors>({});
	let loginNotice = $state<LoginNotice | null>(null);

	const emailError = $derived(getFieldError(fieldErrors, 'email'));
	const passwordError = $derived(getFieldError(fieldErrors, 'password'));

	onMount(() => {
		const initialNotice = auth.consumeLoginNotice();
		if (initialNotice) {
			loginNotice = initialNotice;
		}
	});

	$effect(() => {
		if (auth.loginNotice !== null) {
			loginNotice = auth.consumeLoginNotice();
		}
	});

	async function handleSubmit(event: SubmitEvent) {
		event.preventDefault();
		submitting = true;
		formError = null;
		fieldErrors = {};

		try {
			const response = await auth.login({
				email: email.trim(),
				password,
				remember
			});

			if ('two_factor' in response) {
				await goto('/two-factor-challenge');
				return;
			}
		} catch (error) {
			if (isApiError(error)) {
				fieldErrors = error.errors;
				const hasFieldErrors = Object.keys(error.errors).length > 0;
				if (!hasFieldErrors || error.status !== 422) {
					formError = error.message;
				}
			} else {
				formError = 'Unable to sign in. Try again.';
			}
		} finally {
			submitting = false;
		}
	}
</script>

<svelte:head>
	<title>Sign in</title>
</svelte:head>

<Card>
	<CardHeader>
		<CardTitle>
			<h1 class="text-lg font-medium">Sign in</h1>
		</CardTitle>
	</CardHeader>
	<CardContent class="space-y-4">
		{#if loginNotice === 'deactivated'}
			<Alert variant="destructive">
				<AlertDescription>
					Your account is deactivated. Contact an administrator to restore access.
				</AlertDescription>
			</Alert>
		{/if}

		{#if loginNotice === 'password_reset'}
			<Alert>
				<AlertDescription>
					Your password has been reset. Sign in with your new password.
				</AlertDescription>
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
					aria-describedby={emailError ? 'login-email-error' : undefined}
					bind:value={email}
				/>
				{#if emailError}
					<p id="login-email-error" class="text-xs text-destructive">{emailError}</p>
				{/if}
			</div>

			<div class="space-y-2">
				<div class="flex items-center justify-between gap-2">
					<Label for="password">Password</Label>
					<a
						href="/forgot-password"
						class="text-xs text-muted-foreground underline-offset-4 transition-colors duration-150 hover:text-foreground hover:underline"
					>
						Forgot password?
					</a>
				</div>
				<PasswordInput
					id="password"
					name="password"
					autocomplete="current-password"
					required
					aria-invalid={Boolean(passwordError)}
					aria-describedby={passwordError ? 'login-password-error' : undefined}
					bind:value={password}
				/>
				{#if passwordError}
					<p id="login-password-error" class="text-xs text-destructive">{passwordError}</p>
				{/if}
			</div>

			<div class="flex items-center gap-2">
				<Switch id="remember" bind:checked={remember} />
				<Label for="remember" class="cursor-pointer font-normal">Remember me</Label>
			</div>

			<Button type="submit" class="w-full" disabled={submitting}>
				{submitting ? 'Signing in...' : 'Sign in'}
			</Button>
		</form>
	</CardContent>
</Card>
