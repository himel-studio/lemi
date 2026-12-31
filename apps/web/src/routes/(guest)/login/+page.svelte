<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { createForm, Field, Form } from '@formisch/svelte';
	import { applyApiErrors } from '#lib/forms/api-errors.js';
	import { loginSchema, type LoginFormValues } from '#lib/schemas/auth.js';
	import { auth, type LoginNotice } from '#lib/stores/auth.svelte.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import { Input, PasswordInput } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import { Switch } from '#lib/components/ui/switch/index.js';

	let formError = $state<string | null>(null);
	let loginNotice = $state<LoginNotice | null>(null);

	const form = createForm({
		schema: loginSchema,
		initialInput: {
			email: '',
			password: '',
			remember: false
		}
	});

	async function handleSubmit(output: LoginFormValues) {
		formError = null;
		try {
			const response = await auth.login({
				email: output.email,
				password: output.password,
				remember: output.remember
			});

			if ('two_factor' in response) {
				await goto('/two-factor-challenge');
				return;
			}
		} catch (error) {
			formError = applyApiErrors(form, error, {
				fallbackMessage: 'Unable to sign in. Try again.',
				fields: ['email', 'password', 'remember']
			});
		}
	}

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
	<CardContent class="flex flex-col gap-4">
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

		<Form of={form} onsubmit={handleSubmit} class="flex flex-col gap-4">
			<Field of={form} path={['email']}>
				{#snippet children(field)}
					<div class="flex flex-col gap-2">
						<Label for="login-email">Email</Label>
						<Input
							{...field.props}
							id="login-email"
							type="email"
							autocomplete="email"
							value={field.input ?? ''}
							aria-invalid={!!field.errors}
							aria-describedby={field.errors ? 'login-email-error' : undefined}
						/>
						{#if field.errors}
							<p id="login-email-error" class="text-xs font-medium text-destructive">
								{field.errors[0]}
							</p>
						{/if}
					</div>
				{/snippet}
			</Field>

			<Field of={form} path={['password']}>
				{#snippet children(field)}
					<div class="flex flex-col gap-2">
						<div class="flex items-center justify-between gap-2">
							<Label for="login-password">Password</Label>
							<a
								href="/forgot-password"
								class="text-xs text-muted-foreground underline-offset-4 transition-colors duration-150 hover:text-foreground hover:underline"
							>
								Forgot password?
							</a>
						</div>
						<PasswordInput
							{...field.props}
							id="login-password"
							autocomplete="current-password"
							value={field.input ?? ''}
							aria-invalid={!!field.errors}
							aria-describedby={field.errors ? 'login-password-error' : undefined}
						/>
						{#if field.errors}
							<p id="login-password-error" class="text-xs font-medium text-destructive">
								{field.errors[0]}
							</p>
						{/if}
					</div>
				{/snippet}
			</Field>

			<Field of={form} path={['remember']}>
				{#snippet children(field)}
					{const { oninput, onchange, ...fieldProps } = $derived(field.props)}
					<div class="flex flex-row items-center gap-2">
						<Switch
							{...fieldProps}
							id="login-remember"
							aria-labelledby="login-remember-label"
							checked={field.input ?? false}
							onCheckedChange={(checked) => field.onInput(checked)}
						/>
						<Label
							id="login-remember-label"
							for="login-remember"
							class="cursor-pointer font-normal"
						>
							Remember me
						</Label>
					</div>
				{/snippet}
			</Field>

			<Button type="submit" class="w-full" disabled={form.isSubmitting}>
				{form.isSubmitting ? 'Signing in...' : 'Sign in'}
			</Button>
		</Form>
	</CardContent>
</Card>
