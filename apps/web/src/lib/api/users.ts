import { apiRequest, buildQueryString } from '#lib/api/client.js';
import type { PaginatedResponse, User, UserRole } from '#lib/types/auth.js';

export interface ListUsersParams {
	search?: string;
	role?: string;
	status?: string;
	page?: number;
	per_page?: number;
}

export function listUsers(params: ListUsersParams = {}): Promise<PaginatedResponse<User>> {
	const query = buildQueryString({
		search: params.search,
		role: params.role,
		status: params.status,
		page: params.page,
		per_page: params.per_page
	});
	return apiRequest<PaginatedResponse<User>>(`/api/users${query}`, { method: 'GET' });
}

export function updateUser(
	userId: number,
	payload: { name?: string; email?: string; role?: UserRole }
): Promise<User> {
	return apiRequest<User>(`/api/users/${userId}`, {
		method: 'PATCH',
		body: payload
	});
}

export function toggleUserStatus(userId: number, isActive: boolean): Promise<User> {
	return apiRequest<User>(`/api/users/${userId}/status`, {
		method: 'PATCH',
		body: { is_active: isActive }
	});
}
