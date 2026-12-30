<script lang="ts">
	import { fromAction } from 'svelte/attachments';
	import { defaults, superForm } from 'sveltekit-superforms';
	import { zod4Client } from 'sveltekit-superforms/adapters';
	import { applyApiErrors } from '#lib/forms/api-errors.js';
	import { twoFactorChallengeSchema, type TwoFactorChallengeFormValues } from '#lib/schemas/auth.js';
	import { auth } from '#lib/stores/auth.svelte.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import { Card, CardContent, CardHeader, CardTitle } from '#lib/components/ui/card/index.js';
	import * as Form from '#lib/components/ui/form/index.js';
	import { Input } from '#lib/components/ui/input/index.js';

	let formError = $state<string | null>(null);

	const initialData: TwoFactorChallengeFormValues = {
		mode: 'code',
		code: '',
		recovery_code: ''
	};

	const form = superForm(defaults(initialData, zod4Client(twoFactorChallengeSchema)), {
		id: 'two-factor-challenge-form',
		SPA: true,
		validators: zod4Client(twoFactorChallengeSchema),
		resetForm: false,
		onUpdate: async ({ form: updatedForm }) => {
			formError = null;
			if (!updatedForm.valid) {
				return;
			}

			try {
				const payload =
					updatedForm.data.mode === 'recovery_code'
						? { recovery_code: updatedForm.data.recovery_code.trim() }
						: { code: updatedForm.data.code.replace(/\s+/g, '') };

				await auth.verifyTwoFactor(payload);
			} catch (error) {
				formError = applyApiErrors(updatedForm, error, {
					fallbackMessage: 'Unable to verify code. Try again.',
					fields: updatedForm.data.mode === 'recovery_code' ? ['recovery_code'] : ['code']
				});
			}
		}
	});

	const { form: formData, enhance, submitting } = form;

	const useRecoveryCode = $derived($formData.mode === 'recovery_code');

	function toggleMode() {
		const nextMode = useRecoveryCode ? 'code' : 'recovery_code';
		form.reset({
			data: {
				mode: nextMode,
				code: '',
				recovery_code: ''
			}
		});
		formError = null;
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
	<CardContent class="flex flex-col gap-4">
		{#if formError}
			<Alert variant="destructive">
				<AlertDescription>{formError}</AlertDescription>
			</Alert>
		{/if}

		<form method="POST" class="flex flex-col gap-4" {@attach fromAction(enhance)} novalidate>
			{#if useRecoveryCode}
				<Form.Field {form} name="recovery_code">
					<Form.Control>
						{#snippet children({ props })}
							<Form.Label>Recovery code</Form.Label>
							<Input
								{...props}
								type="text"
								autocomplete="one-time-code"
								bind:value={$formData.recovery_code}
							/>
						{/snippet}
					</Form.Control>
					<Form.FieldErrors />
				</Form.Field>
			{:else}
				<Form.Field {form} name="code">
					<Form.Control>
						{#snippet children({ props })}
							<Form.Label>Authentication code</Form.Label>
							<Input
								{...props}
								type="text"
								inputmode="numeric"
								autocomplete="one-time-code"
								maxlength={12}
								bind:value={$formData.code}
							/>
						{/snippet}
					</Form.Control>
					<Form.FieldErrors />
				</Form.Field>
			{/if}

			<Form.Button class="w-full" disabled={$submitting}>
				{$submitting ? 'Verifying...' : 'Verify'}
			</Form.Button>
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
