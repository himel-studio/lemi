export type UserRole = 'user' | 'staff' | 'admin';

export interface User {
	id: number;
	name: string;
	email: string;
	role: UserRole;
	is_active: boolean;
	deactivated_at: string | null;
	two_factor_enabled: boolean;
	requires_two_factor_setup: boolean;
	created_at: string;
	updated_at: string;
}

export type InvitationStatus = 'pending' | 'accepted' | 'revoked' | 'expired';

export interface UserInvitation {
	id: number;
	name: string | null;
	email: string;
	role: UserRole;
	status: InvitationStatus;
	invited_by: { id: number; name: string; email: string } | null;
	expires_at: string;
	accepted_at: string | null;
	revoked_at: string | null;
	created_at: string;
}

export interface InvitationPreview {
	name: string | null;
	email: string;
	role: UserRole;
	expires_at: string;
}

export interface SessionItem {
	id: string;
	ip_address: string | null;
	user_agent: string | null;
	device: string;
	last_activity: string;
	is_current: boolean;
}

export interface PaginationLinks {
	first: string | null;
	last: string | null;
	prev: string | null;
	next: string | null;
}

export interface PaginationMeta {
	current_page: number;
	from: number | null;
	last_page: number;
	per_page: number;
	to: number | null;
	total: number;
}

export interface PaginatedResponse<T> {
	data: T[];
	links: PaginationLinks;
	meta: PaginationMeta;
}

export type ValidationErrors = Record<string, string[]>;

export type LoginResponse = { two_factor: true } | User;

export interface MessageResponse {
	message: string;
}

export interface ConfirmedPasswordStatusResponse {
	confirmed: boolean;
}

export interface TwoFactorQrCodeResponse {
	svg: string;
	url: string;
}

export interface TwoFactorSecretKeyResponse {
	secretKey: string;
}
