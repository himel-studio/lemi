<script lang="ts">
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { createForm, Field, Form, reset } from '@formisch/svelte';
	import { resetPassword } from '#lib/api/auth.js';
	import { applyApiErrors } from '#lib/forms/api-errors.js';
	import { resetPasswordSchema, type ResetPasswordFormValues } from '#lib/schemas/auth.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Input, PasswordInput } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import { Skeleton } from '#lib/components/ui/skeleton/index.js';

	let token = $state('');
	let paramsCaptured = $state(false);
	let formError = $state<string | null>(null);

	const form = createForm({
		schema: resetPasswordSchema,
		initialInput: {
			email: '',
			password: '',
			password_confirmation: ''
		}
	});

	async function handleSubmit(output: ResetPasswordFormValues) {
		formError = null;
		try {
			await resetPassword({
				token,
				email: output.email,
				password: output.password,
				password_confirmation: output.password_confirmation
			});
			auth.setLoginNotice('password_reset');
			await goto('/login', { replace: true });
		} catch (error) {
			formError = applyApiErrors(form, error, {
				fallbackMessage: 'Unable to reset password. Try again.',
				fields: ['email', 'password', 'password_confirmation']
			});
		}
	}

	onMount(() => {
		if (!paramsCaptured) {
			token = page.url.searchParams.get('token') ?? '';
			const initialEmail = page.url.searchParams.get('email') ?? '';
			if (initialEmail) {
				reset(form, {
					initialInput: {
						email: initialEmail,
						password: '',
						password_confirmation: ''
					}
				});
			}
			paramsCaptured = true;
			void goto(page.url.pathname, { state: {}, shallow: true, replace: true });
		}
	});
</script>

<svelte:head>
	<title>Reset password</title>
</svelte:head>

<div class="flex flex-col gap-6">
	<h1 class="text-center text-lg font-medium tracking-tight text-foreground">Reset password</h1>

	<div class="flex flex-col gap-4">
		{#if !paramsCaptured}
			<div class="flex flex-col gap-4" role="status" aria-busy="true">
				<span class="sr-only">Loading form</span>
				<div class="flex flex-col gap-2">
					<Skeleton class="h-4 w-12" />
					<Skeleton class="h-9 w-full rounded-4xl" />
				</div>
				<div class="flex flex-col gap-2">
					<Skeleton class="h-4 w-24" />
					<Skeleton class="h-9 w-full rounded-4xl" />
					<Skeleton class="h-3.5 w-64 max-w-full" />
				</div>
				<div class="flex flex-col gap-2">
					<Skeleton class="h-4 w-32" />
					<Skeleton class="h-9 w-full rounded-4xl" />
				</div>
				<Skeleton class="h-9 w-full rounded-4xl" />
				<Skeleton class="mx-auto mt-2 h-4 w-24" />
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

			<Form of={form} onsubmit={handleSubmit} class="flex flex-col gap-4">
				<Field of={form} path={['email']}>
					{#snippet children(field)}
						<div class="flex flex-col gap-2">
							<Label for="reset-email">Email</Label>
							<Input
								{...field.props}
								id="reset-email"
								type="email"
								autocomplete="email"
								value={field.input ?? ''}
								aria-invalid={!!field.errors}
								aria-describedby={field.errors ? 'reset-email-error' : undefined}
							/>
							{#if field.errors}
								<p id="reset-email-error" class="text-xs font-medium text-destructive">
									{field.errors[0]}
								</p>
							{/if}
						</div>
					{/snippet}
				</Field>

				<Field of={form} path={['password']}>
					{#snippet children(field)}
						<div class="flex flex-col gap-2">
							<Label for="reset-password">New password</Label>
							<PasswordInput
								{...field.props}
								id="reset-password"
								autocomplete="new-password"
								value={field.input ?? ''}
								aria-invalid={!!field.errors}
								aria-describedby={field.errors
									? 'reset-password-description reset-password-error'
									: 'reset-password-description'}
							/>
							<p id="reset-password-description" class="text-xs text-muted-foreground">
								At least 12 characters, with upper and lower case letters and a number.
							</p>
							{#if field.errors}
								<p id="reset-password-error" class="text-xs font-medium text-destructive">
									{field.errors[0]}
								</p>
							{/if}
						</div>
					{/snippet}
				</Field>

				<Field of={form} path={['password_confirmation']}>
					{#snippet children(field)}
						<div class="flex flex-col gap-2">
							<Label for="reset-password-confirmation">Confirm password</Label>
							<PasswordInput
								{...field.props}
								id="reset-password-confirmation"
								autocomplete="new-password"
								value={field.input ?? ''}
								aria-invalid={!!field.errors}
								aria-describedby={field.errors
									? 'reset-password-confirmation-error'
									: undefined}
							/>
							{#if field.errors}
								<p
									id="reset-password-confirmation-error"
									class="text-xs font-medium text-destructive"
								>
									{field.errors[0]}
								</p>
							{/if}
						</div>
					{/snippet}
				</Field>

				<Button type="submit" class="w-full" disabled={form.isSubmitting}>
					{form.isSubmitting ? 'Resetting...' : 'Reset password'}
				</Button>
			</Form>

			<div class="pt-2 text-center">
				<a
					href="/login"
					class="text-sm text-muted-foreground underline-offset-4 transition-colors duration-150 hover:text-foreground hover:underline"
				>
					Back to sign in
				</a>
			</div>
		{/if}
	</div>
</div>
