<script lang="ts">
	import { onMount } from 'svelte';
	import { fromAction } from 'svelte/attachments';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { defaults, superForm } from 'sveltekit-superforms';
	import { zod4Client } from 'sveltekit-superforms/adapters';
	import { resetPassword } from '#lib/api/auth.js';
	import { applyApiErrors } from '#lib/forms/api-errors.js';
	import { resetPasswordSchema } from '#lib/schemas/auth.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import * as Form from '#lib/components/ui/form/index.js';
	import { Input, PasswordInput } from '#lib/components/ui/input/index.js';
	import { Skeleton } from '#lib/components/ui/skeleton/index.js';

	let token = $state('');
	let paramsCaptured = $state(false);
	let formError = $state<string | null>(null);

	const form = superForm(
		defaults(
			{
				email: '',
				password: '',
				password_confirmation: ''
			},
			zod4Client(resetPasswordSchema)
		),
		{
			id: 'reset-password-form',
			SPA: true,
			validators: zod4Client(resetPasswordSchema),
			resetForm: false,
			onUpdate: async ({ form: updatedForm }) => {
				formError = null;
				if (!updatedForm.valid) {
					return;
				}

				try {
					await resetPassword({
						token,
						email: updatedForm.data.email.trim(),
						password: updatedForm.data.password,
						password_confirmation: updatedForm.data.password_confirmation
					});
					auth.setLoginNotice('password_reset');
					await goto('/login', { replace: true });
				} catch (error) {
					formError = applyApiErrors(updatedForm, error, {
						fallbackMessage: 'Unable to reset password. Try again.'
					});
				}
			}
		}
	);

	const { form: formData, enhance, submitting } = form;

	onMount(() => {
		if (!paramsCaptured) {
			token = page.url.searchParams.get('token') ?? '';
			const initialEmail = page.url.searchParams.get('email') ?? '';
			if (initialEmail) {
				form.form.update(
					(current) => ({
						...current,
						email: initialEmail
					}),
					{ taint: false }
				);
			}
			paramsCaptured = true;
			void goto(page.url.pathname, { state: {}, shallow: true, replace: true });
		}
	});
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
	<CardContent class="flex flex-col gap-4">
		{#if !paramsCaptured}
			<div class="flex flex-col gap-4">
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
							<Form.Label>New password</Form.Label>
							<PasswordInput
								{...props}
								autocomplete="new-password"
								bind:value={$formData.password}
							/>
						{/snippet}
					</Form.Control>
					<Form.Description>
						At least 12 characters, with upper and lower case letters and a number.
					</Form.Description>
					<Form.FieldErrors />
				</Form.Field>

				<Form.Field {form} name="password_confirmation">
					<Form.Control>
						{#snippet children({ props })}
							<Form.Label>Confirm password</Form.Label>
							<PasswordInput
								{...props}
								autocomplete="new-password"
								bind:value={$formData.password_confirmation}
							/>
						{/snippet}
					</Form.Control>
					<Form.FieldErrors />
				</Form.Field>

				<Form.Button class="w-full" disabled={$submitting}>
					{$submitting ? 'Resetting...' : 'Reset password'}
				</Form.Button>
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
