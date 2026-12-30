import type { InvitationStatus, UserRole } from '#lib/types/auth.js';

const ROLE_LABELS: Record<UserRole, string> = {
	admin: 'Admin',
	staff: 'Staff',
	user: 'User'
};

const INVITATION_STATUS_LABELS: Record<InvitationStatus, string> = {
	pending: 'Pending',
	accepted: 'Accepted',
	revoked: 'Revoked',
	expired: 'Expired'
};

const dateTimeFormatter = new Intl.DateTimeFormat('en-US', {
	dateStyle: 'medium',
	timeStyle: 'short'
});

const dateFormatter = new Intl.DateTimeFormat('en-US', {
	dateStyle: 'medium'
});

export function formatRole(role: UserRole): string {
	return ROLE_LABELS[role] ?? role;
}

export function formatInvitationStatus(status: InvitationStatus): string {
	return INVITATION_STATUS_LABELS[status] ?? status;
}

export function formatDateTime(value: string | null | undefined): string {
	if (!value) {
		return '—';
	}
	const parsed = new Date(value);
	if (Number.isNaN(parsed.getTime())) {
		return '—';
	}
	return dateTimeFormatter.format(parsed);
}

export function formatDate(value: string | null | undefined): string {
	if (!value) {
		return '—';
	}
	const parsed = new Date(value);
	if (Number.isNaN(parsed.getTime())) {
		return '—';
	}
	return dateFormatter.format(parsed);
}
