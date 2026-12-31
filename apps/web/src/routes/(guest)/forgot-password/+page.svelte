<script lang="ts">
	import { createForm, Field, Form } from '@formisch/svelte';
	import { forgotPassword } from '#lib/api/auth.js';
	import { applyApiErrors } from '#lib/forms/api-errors.js';
	import { forgotPasswordSchema, type ForgotPasswordFormValues } from '#lib/schemas/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';

	let confirmationMessage = $state<string | null>(null);
	let formError = $state<string | null>(null);

	const form = createForm({
		schema: forgotPasswordSchema,
		initialInput: {
			email: ''
		}
	});

	async function handleSubmit(output: ForgotPasswordFormValues) {
		confirmationMessage = null;
		formError = null;
		try {
			const response = await forgotPassword({ email: output.email });
			confirmationMessage =
				response?.message || 'If an account matches that email, a reset link has been sent.';
		} catch (error) {
			formError = applyApiErrors(form, error, {
				fallbackMessage: 'Unable to send reset link. Try again.',
				fields: ['email']
			});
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

		<Form of={form} onsubmit={handleSubmit} class="flex flex-col gap-4">
			<Field of={form} path={['email']}>
				{#snippet children(field)}
					<div class="flex flex-col gap-2">
						<Label for="forgot-email">Email</Label>
						<Input
							{...field.props}
							id="forgot-email"
							type="email"
							autocomplete="email"
							value={field.input ?? ''}
							aria-invalid={!!field.errors}
							aria-describedby={field.errors ? 'forgot-email-error' : undefined}
						/>
						{#if field.errors}
							<p id="forgot-email-error" class="text-xs font-medium text-destructive">
								{field.errors[0]}
							</p>
						{/if}
					</div>
				{/snippet}
			</Field>

			<Button type="submit" class="w-full" disabled={form.isSubmitting}>
				{form.isSubmitting ? 'Sending...' : 'Send reset link'}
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
	</CardContent>
</Card>
