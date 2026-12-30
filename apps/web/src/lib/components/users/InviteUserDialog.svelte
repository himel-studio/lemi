<script lang="ts">
	import { getFieldError, isApiError } from '#lib/api/client.js';
	import { createInvitation } from '#lib/api/invitations.js';
	import { formatRole } from '#lib/format.js';
	import type { UserInvitation, UserRole, ValidationErrors } from '#lib/types/auth.js';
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

	let name = $state('');
	let email = $state('');
	let role = $state<UserRole>('user');
	let submitting = $state(false);
	let formError = $state<string | null>(null);
	let fieldErrors = $state<ValidationErrors>({});

	const nameError = $derived(getFieldError(fieldErrors, 'name'));
	const emailError = $derived(getFieldError(fieldErrors, 'email'));
	const roleError = $derived(getFieldError(fieldErrors, 'role'));

	$effect(() => {
		if (open) {
			formError = null;
			fieldErrors = {};
		} else {
			name = '';
			email = '';
			role = 'user';
			formError = null;
			fieldErrors = {};
		}
	});

	function handleOpenChange(nextOpen: boolean) {
		if (submitting && !nextOpen) {
			return;
		}
		onOpenChange(nextOpen);
	}

	async function handleSubmit(event: SubmitEvent) {
		event.preventDefault();
		submitting = true;
		formError = null;
		fieldErrors = {};

		try {
			const trimmedName = name.trim();
			const invitation = await createInvitation({
				name: trimmedName || undefined,
				email: email.trim(),
				role
			});
			onCreated(invitation);
			onOpenChange(false);
		} catch (error) {
			if (isApiError(error)) {
				fieldErrors = error.errors;
				const hasFieldErrors = Object.keys(error.errors).length > 0;
				if (!hasFieldErrors || error.status !== 422) {
					formError = error.message;
				}
			} else {
				formError = 'Unable to send invitation. Try again.';
			}
		} finally {
			submitting = false;
		}
	}
</script>

<Dialog.Root {open} onOpenChange={handleOpenChange}>
	<Dialog.Content
		escapeKeydownBehavior={submitting ? 'ignore' : 'close'}
		interactOutsideBehavior={submitting ? 'ignore' : 'close'}
		showCloseButton={!submitting}
	>
		<Dialog.Header>
			<Dialog.Title>Invite user</Dialog.Title>
		</Dialog.Header>

		{#if formError}
			<Alert variant="destructive">
				<AlertDescription>{formError}</AlertDescription>
			</Alert>
		{/if}

		<form class="space-y-4" onsubmit={handleSubmit} novalidate>
			<div class="space-y-2">
				<Label for="invite-name">Name (optional)</Label>
				<Input
					id="invite-name"
					name="name"
					type="text"
					autocomplete="name"
					aria-invalid={Boolean(nameError)}
					aria-describedby={nameError ? 'invite-name-error' : undefined}
					bind:value={name}
				/>
				{#if nameError}
					<p id="invite-name-error" class="text-xs text-destructive">{nameError}</p>
				{/if}
			</div>

			<div class="space-y-2">
				<Label for="invite-email">Email</Label>
				<Input
					id="invite-email"
					name="email"
					type="email"
					autocomplete="email"
					required
					aria-invalid={Boolean(emailError)}
					aria-describedby={emailError ? 'invite-email-error' : undefined}
					bind:value={email}
				/>
				{#if emailError}
					<p id="invite-email-error" class="text-xs text-destructive">{emailError}</p>
				{/if}
			</div>

			<div class="space-y-2">
				<Label for="invite-role">Role</Label>
				<Select.Root
					type="single"
					value={role}
					onValueChange={(value) => {
						if (value === 'user' || value === 'staff' || value === 'admin') {
							role = value;
						}
					}}
				>
					<Select.Trigger
						id="invite-role"
						class="w-full"
						aria-invalid={Boolean(roleError)}
						aria-describedby={roleError ? 'invite-role-error' : undefined}
					>
						<span>{formatRole(role)}</span>
					</Select.Trigger>
					<Select.Content>
						<Select.Item value="user" label="User" />
						<Select.Item value="staff" label="Staff" />
						<Select.Item value="admin" label="Admin" />
					</Select.Content>
				</Select.Root>
				{#if roleError}
					<p id="invite-role-error" class="text-xs text-destructive">{roleError}</p>
				{/if}
			</div>

			<Dialog.Footer>
				<Button
					type="button"
					variant="outline"
					disabled={submitting}
					onclick={() => handleOpenChange(false)}
				>
					Cancel
				</Button>
				<Button type="submit" disabled={submitting}>
					{submitting ? 'Sending...' : 'Send invitation'}
				</Button>
			</Dialog.Footer>
		</form>
	</Dialog.Content>
</Dialog.Root>
