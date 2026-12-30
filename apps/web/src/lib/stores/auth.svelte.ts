import {
	fetchCurrentUser,
	login as apiLogin,
	logout as apiLogout,
	twoFactorChallenge
} from '#lib/api/auth.js';
import { isApiError } from '#lib/api/client.js';
import type { LoginResponse, User } from '#lib/types/auth.js';

class AuthStore {
	user = $state<User | null>(null);
	initialized = $state(false);
	loading = $state(false);
	deactivatedOnHydrate = $state(false);

	isAuthenticated = $derived(this.user !== null);
	isAdmin = $derived(this.user?.role === 'admin');
	isStaff = $derived(this.user?.role === 'staff');
	canManageUsers = $derived(this.user?.role === 'admin' || this.user?.role === 'staff');
	requiresTwoFactorSetup = $derived(Boolean(this.user?.requires_two_factor_setup));

	private hydratePromise: Promise<User | null> | null = null;

	async hydrate(): Promise<User | null> {
		if (this.initialized) {
			return this.user;
		}
		if (this.hydratePromise) {
			return this.hydratePromise;
		}

		this.loading = true;
		this.deactivatedOnHydrate = false;
		this.hydratePromise = fetchCurrentUser({ suppressErrorHandler: true })
			.then((currentUser) => {
				this.user = currentUser;
				return currentUser;
			})
			.catch((error) => {
				if (isApiError(error) && error.status === 403 && error.code === 'account_deactivated') {
					this.deactivatedOnHydrate = true;
				}
				this.user = null;
				return null;
			})
			.finally(() => {
				this.initialized = true;
				this.loading = false;
				this.hydratePromise = null;
			});

		return this.hydratePromise;
	}

	async login(payload: {
		email: string;
		password: string;
		remember?: boolean;
	}): Promise<LoginResponse> {
		this.loading = true;
		try {
			const response = await apiLogin(payload);
			if (!('two_factor' in response)) {
				this.user = response;
				this.deactivatedOnHydrate = false;
				this.initialized = true;
			}
			return response;
		} finally {
			this.loading = false;
		}
	}

	async verifyTwoFactor(payload: { code: string } | { recovery_code: string }): Promise<User> {
		this.loading = true;
		try {
			const verifiedUser = await twoFactorChallenge(payload);
			this.user = verifiedUser;
			this.deactivatedOnHydrate = false;
			this.initialized = true;
			return verifiedUser;
		} finally {
			this.loading = false;
		}
	}

	async logout(): Promise<void> {
		this.loading = true;
		try {
			await apiLogout();
		} catch (error) {
			if (!(isApiError(error) && (error.status === 401 || error.status === 419))) {
				throw error;
			}
		} finally {
			this.user = null;
			this.deactivatedOnHydrate = false;
			this.initialized = true;
			this.loading = false;
		}
	}

	async refreshUser(options?: { throwOnError?: boolean }): Promise<User | null> {
		try {
			const currentUser = await fetchCurrentUser({ suppressErrorHandler: true });
			this.user = currentUser;
			this.deactivatedOnHydrate = false;
			this.initialized = true;
			return currentUser;
		} catch (error) {
			if (
				isApiError(error) &&
				(error.status === 401 || (error.status === 403 && error.code === 'account_deactivated'))
			) {
				this.user = null;
			}
			if (options?.throwOnError) {
				throw error;
			}
			return this.user;
		}
	}

	setUser(nextUser: User): void {
		this.user = nextUser;
		this.deactivatedOnHydrate = false;
		this.initialized = true;
	}

	consumeDeactivatedOnHydrate(): boolean {
		const value = this.deactivatedOnHydrate;
		this.deactivatedOnHydrate = false;
		return value;
	}

	clear(): void {
		this.user = null;
		this.deactivatedOnHydrate = false;
		this.initialized = true;
	}
}

export const auth = new AuthStore();
