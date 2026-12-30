<script lang="ts">
	import { onMount } from 'svelte';
	import { fromAction } from 'svelte/attachments';
	import { goto } from '$app/navigation';
	import { defaults, superForm } from 'sveltekit-superforms';
	import { zod4Client } from 'sveltekit-superforms/adapters';
	import { applyApiErrors } from '#lib/forms/api-errors.js';
	import { loginSchema } from '#lib/schemas/auth.js';
	import { auth, type LoginNotice } from '#lib/stores/auth.svelte.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import * as Form from '#lib/components/ui/form/index.js';
	import { Input, PasswordInput } from '#lib/components/ui/input/index.js';
	import { Switch } from '#lib/components/ui/switch/index.js';

	let formError = $state<string | null>(null);
	let loginNotice = $state<LoginNotice | null>(null);

	const form = superForm(
		defaults(
			{
				email: '',
				password: '',
				remember: false
			},
			zod4Client(loginSchema)
		),
		{
			id: 'login-form',
			SPA: true,
			validators: zod4Client(loginSchema),
			resetForm: false,
			onUpdate: async ({ form: updatedForm }) => {
				formError = null;
				if (!updatedForm.valid) {
					return;
				}

				try {
					const response = await auth.login({
						email: updatedForm.data.email.trim(),
						password: updatedForm.data.password,
						remember: updatedForm.data.remember
					});

					if ('two_factor' in response) {
						await goto('/two-factor-challenge');
						return;
					}
				} catch (error) {
					formError = applyApiErrors(updatedForm, error, {
						fallbackMessage: 'Unable to sign in. Try again.'
					});
				}
			}
		}
	);

	const { form: formData, enhance, submitting } = form;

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

		<form method="POST" class="flex flex-col gap-4" {@attach fromAction(enhance)} novalidate>
			<Form.Field {form} name="email">
				<Form.Control>
					{#snippet children({ props })}
						<Form.Label>Email</Form.Label>
						<Input
							{...props}
							type="email"
							autocomplete="email"
							bind:value={$formData.email}
						/>
					{/snippet}
				</Form.Control>
				<Form.FieldErrors />
			</Form.Field>

			<Form.Field {form} name="password">
				<Form.Control>
					{#snippet children({ props })}
						<div class="flex items-center justify-between gap-2">
							<Form.Label>Password</Form.Label>
							<a
								href="/forgot-password"
								class="text-xs text-muted-foreground underline-offset-4 transition-colors duration-150 hover:text-foreground hover:underline"
							>
								Forgot password?
							</a>
						</div>
						<PasswordInput
							{...props}
							autocomplete="current-password"
							bind:value={$formData.password}
						/>
					{/snippet}
				</Form.Control>
				<Form.FieldErrors />
			</Form.Field>

			<Form.Field {form} name="remember" class="flex-row items-center gap-2">
				<Form.Control>
					{#snippet children({ props })}
						<Switch {...props} bind:checked={$formData.remember} />
						<Form.Label class="cursor-pointer font-normal">Remember me</Form.Label>
					{/snippet}
				</Form.Control>
			</Form.Field>

			<Form.Button class="w-full" disabled={$submitting}>
				{$submitting ? 'Signing in...' : 'Sign in'}
			</Form.Button>
		</form>
	</CardContent>
</Card>
