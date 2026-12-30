import { apiRequest, buildQueryString } from '#lib/api/client.js';
import type {
	InvitationPreview,
	PaginatedResponse,
	User,
	UserInvitation,
	UserRole
} from '#lib/types/auth.js';

export interface ListInvitationsParams {
	status?: string;
	page?: number;
}

export function listInvitations(
	params: ListInvitationsParams = {}
): Promise<PaginatedResponse<UserInvitation>> {
	const query = buildQueryString({
		status: params.status,
		page: params.page
	});
	return apiRequest<PaginatedResponse<UserInvitation>>(`/api/invitations${query}`, {
		method: 'GET'
	});
}

export function createInvitation(payload: {
	name?: string;
	email: string;
	role: UserRole;
}): Promise<UserInvitation> {
	return apiRequest<UserInvitation>('/api/invitations', {
		method: 'POST',
		body: payload
	});
}

export function resendInvitation(invitationId: number): Promise<UserInvitation> {
	return apiRequest<UserInvitation>(`/api/invitations/${invitationId}/resend`, {
		method: 'POST'
	});
}

export function revokeInvitation(invitationId: number): Promise<void> {
	return apiRequest<void>(`/api/invitations/${invitationId}`, {
		method: 'DELETE'
	});
}

export function previewInvitation(token: string): Promise<InvitationPreview> {
	return apiRequest<InvitationPreview>(`/api/invitations/${encodeURIComponent(token)}`, {
		method: 'GET',
		suppressErrorHandler: true
	});
}

export function acceptInvitation(
	token: string,
	payload: {
		name: string;
		password: string;
		password_confirmation: string;
	}
): Promise<User> {
	return apiRequest<User>(`/api/invitations/${encodeURIComponent(token)}/accept`, {
		method: 'POST',
		body: payload,
		suppressErrorHandler: true
	});
}
