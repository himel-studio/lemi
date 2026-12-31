<script lang="ts">
	import { createForm, Field, Form, reset } from '@formisch/svelte';
	import { createInvitation } from '#lib/api/invitations.js';
	import { formatRole } from '#lib/format.js';
	import { applyApiErrors, clearFieldErrors } from '#lib/forms/api-errors.js';
	import { inviteUserSchema, type InviteUserFormValues } from '#lib/schemas/auth.js';
	import type { UserInvitation, UserRole } from '#lib/types/auth.js';
	import { Alert, AlertDescription } from '#lib/components/ui/alert/index.js';
	import { Button } from '#lib/components/ui/button/index.js';
	import * as Dialog from '#lib/components/ui/dialog/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import * as Select from '#lib/components/ui/select/index.js';

	interface Props {
		open: boolean;
		onOpenChange: (open: boolean) => void;
		onCreated: (invitation: UserInvitation) => void;
	}

	let { open, onOpenChange, onCreated }: Props = $props();

	let formError = $state<string | null>(null);

	const form = createForm({
		schema: inviteUserSchema,
		initialInput: {
			name: '',
			email: '',
			role: 'user'
		}
	});

	async function handleSubmit(output: InviteUserFormValues) {
		formError = null;
		try {
			const invitation = await createInvitation({
				name: output.name || undefined,
				email: output.email,
				role: output.role
			});
			onCreated(invitation);
			onOpenChange(false);
		} catch (error) {
			formError = applyApiErrors(form, error, {
				fallbackMessage: 'Unable to send invitation. Try again.',
				fields: ['name', 'email', 'role']
			});
		}
	}

	$effect(() => {
		if (open) {
			formError = null;
			clearFieldErrors(form, ['name', 'email', 'role']);
		} else {
			reset(form);
			formError = null;
		}
	});

	function handleOpenChange(nextOpen: boolean) {
		if (form.isSubmitting && !nextOpen) {
			return;
		}
		onOpenChange(nextOpen);
	}
</script>

<Dialog.Root {open} onOpenChange={handleOpenChange}>
	<Dialog.Content
		escapeKeydownBehavior={form.isSubmitting ? 'ignore' : 'close'}
		interactOutsideBehavior={form.isSubmitting ? 'ignore' : 'close'}
		showCloseButton={!form.isSubmitting}
	>
		<Dialog.Header>
			<Dialog.Title>Invite user</Dialog.Title>
		</Dialog.Header>

		{#if formError}
			<Alert variant="destructive">
				<AlertDescription>{formError}</AlertDescription>
			</Alert>
		{/if}

		<Form of={form} onsubmit={handleSubmit} class="flex flex-col gap-4">
			<Field of={form} path={['name']}>
				{#snippet children(field)}
					<div class="flex flex-col gap-2">
						<Label for="invite-name">Name (optional)</Label>
						<Input
							{...field.props}
							id="invite-name"
							type="text"
							autocomplete="name"
							value={field.input ?? ''}
							aria-invalid={!!field.errors}
							aria-describedby={field.errors ? 'invite-name-error' : undefined}
						/>
						{#if field.errors}
							<p id="invite-name-error" class="text-xs font-medium text-destructive">
								{field.errors[0]}
							</p>
						{/if}
					</div>
				{/snippet}
			</Field>

			<Field of={form} path={['email']}>
				{#snippet children(field)}
					<div class="flex flex-col gap-2">
						<Label for="invite-email">Email</Label>
						<Input
							{...field.props}
							id="invite-email"
							type="email"
							autocomplete="email"
							value={field.input ?? ''}
							aria-invalid={!!field.errors}
							aria-describedby={field.errors ? 'invite-email-error' : undefined}
						/>
						{#if field.errors}
							<p id="invite-email-error" class="text-xs font-medium text-destructive">
								{field.errors[0]}
							</p>
						{/if}
					</div>
				{/snippet}
			</Field>

			<Field of={form} path={['role']}>
				{#snippet children(field)}
					{const { oninput, onchange, ...fieldProps } = $derived(field.props)}
					<div class="flex flex-col gap-2">
						<Label id="invite-role-label" for="invite-role">Role</Label>
						<Select.Root
							type="single"
							value={field.input ?? 'user'}
							onValueChange={(value) => field.onInput(value as UserRole)}
						>
							<Select.Trigger
								{...fieldProps}
								id="invite-role"
								aria-labelledby="invite-role-label"
								aria-invalid={!!field.errors}
								aria-describedby={field.errors ? 'invite-role-error' : undefined}
								class="w-full"
							>
								<span>{formatRole((field.input ?? 'user') as UserRole)}</span>
							</Select.Trigger>
							<Select.Content>
								<Select.Group>
									<Select.Item value="user" label="User" />
									<Select.Item value="staff" label="Staff" />
									<Select.Item value="admin" label="Admin" />
								</Select.Group>
							</Select.Content>
						</Select.Root>
						{#if field.errors}
							<p id="invite-role-error" class="text-xs font-medium text-destructive">
								{field.errors[0]}
							</p>
						{/if}
					</div>
				{/snippet}
			</Field>

			<Dialog.Footer>
				<Button
					type="button"
					variant="outline"
					disabled={form.isSubmitting}
					onclick={() => handleOpenChange(false)}
				>
					Cancel
				</Button>
				<Button type="submit" disabled={form.isSubmitting}>
					{form.isSubmitting ? 'Sending...' : 'Send invitation'}
				</Button>
			</Dialog.Footer>
		</Form>
	</Dialog.Content>
</Dialog.Root>
