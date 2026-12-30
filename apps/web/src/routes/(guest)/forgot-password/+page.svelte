<script lang="ts">
	import { fromAction } from 'svelte/attachments';
	import { defaults, superForm } from 'sveltekit-superforms';
	import { zod4Client } from 'sveltekit-superforms/adapters';
	import { forgotPassword } from '#lib/api/auth.js';
	import { applyApiErrors } from '#lib/forms/api-errors.js';
	import { forgotPasswordSchema } from '#lib/schemas/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import * as Form from '#lib/components/ui/form/index.js';
	import { Input } from '#lib/components/ui/input/index.js';

	let confirmationMessage = $state<string | null>(null);
	let formError = $state<string | null>(null);

	const form = superForm(
		defaults(
			{
				email: ''
			},
			zod4Client(forgotPasswordSchema)
		),
		{
			id: 'forgot-password-form',
			SPA: true,
			validators: zod4Client(forgotPasswordSchema),
			resetForm: false,
			onUpdate: async ({ form: updatedForm }) => {
				confirmationMessage = null;
				formError = null;
				if (!updatedForm.valid) {
					return;
				}

				try {
					const response = await forgotPassword({ email: updatedForm.data.email.trim() });
					confirmationMessage =
						response?.message || 'If an account matches that email, a reset link has been sent.';
				} catch (error) {
					formError = applyApiErrors(updatedForm, error, {
						fallbackMessage: 'Unable to send reset link. Try again.'
					});
				}
			}
		}
	);

	const { form: formData, enhance, submitting } = form;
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
	<CardContent class="flex flex-col gap-4">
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

			<Form.Button class="w-full" disabled={$submitting}>
				{$submitting ? 'Sending...' : 'Send reset link'}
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
	</CardContent>
</Card>
