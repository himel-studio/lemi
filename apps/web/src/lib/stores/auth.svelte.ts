import {
	fetchCurrentUser,
	login as apiLogin,
	logout as apiLogout,
	twoFactorChallenge
} from '#lib/api/auth.js';
import { isApiError } from '#lib/api/client.js';
import type { LoginResponse, User } from '#lib/types/auth.js';

export type LoginNotice = 'deactivated' | 'password_reset';

const AUTH_CHANNEL_NAME = 'lemi-auth';
const AUTH_STORAGE_KEY = 'lemi:auth:event';

class AuthStore {
	user = $state<User | null>(null);
	initialized = $state(false);
	loading = $state(false);
	deactivatedOnHydrate = $state(false);
	loginNotice = $state<LoginNotice | null>(null);

	isAuthenticated = $derived(this.user !== null);
	isAdmin = $derived(this.user?.role === 'admin');
	isStaff = $derived(this.user?.role === 'staff');
	canManageUsers = $derived(this.user?.role === 'admin' || this.user?.role === 'staff');
	requiresTwoFactorSetup = $derived(Boolean(this.user?.requires_two_factor_setup));

	private hydratePromise: Promise<User | null> | null = null;
	private authEpoch = 0;
	private refreshController: AbortController | null = null;
	private hydrateController: AbortController | null = null;
	private channel: BroadcastChannel | null = null;

	private invalidatePending(): void {
		this.authEpoch += 1;
		this.refreshController?.abort();
		this.refreshController = null;
		this.hydrateController?.abort();
		this.hydrateController = null;
		this.hydratePromise = null;
	}

	private broadcastSignedOut(): void {
		const payload = { type: 'signed_out', at: Date.now() };
		if (this.channel) {
			try {
				this.channel.postMessage(payload);
			} catch {
			}
		} else if (typeof BroadcastChannel !== 'undefined') {
			try {
				const transientChannel = new BroadcastChannel(AUTH_CHANNEL_NAME);
				transientChannel.postMessage(payload);
				transientChannel.close();
			} catch {
			}
		}

		if (typeof window !== 'undefined') {
			try {
				window.localStorage.setItem(AUTH_STORAGE_KEY, JSON.stringify(payload));
				window.localStorage.removeItem(AUTH_STORAGE_KEY);
			} catch {
			}
		}
	}

	initCrossTabSync(): () => void {
		if (typeof window === 'undefined') {
			return () => {};
		}

		const handleRemoteSignedOut = () => {
			this.clear({ broadcast: false });
		};

		let channel: BroadcastChannel | null = null;
		if (typeof BroadcastChannel !== 'undefined') {
			try {
				channel = new BroadcastChannel(AUTH_CHANNEL_NAME);
				this.channel = channel;
				channel.onmessage = (event: MessageEvent) => {
					const data = event.data as { type?: unknown } | null;
					if (data && data.type === 'signed_out') {
						handleRemoteSignedOut();
					}
				};
			} catch {
				channel = null;
			}
		}

		const handleStorage = (event: StorageEvent) => {
			if (event.key !== AUTH_STORAGE_KEY || !event.newValue) {
				return;
			}
			try {
				const parsed = JSON.parse(event.newValue) as { type?: unknown } | null;
				if (parsed && parsed.type === 'signed_out') {
					handleRemoteSignedOut();
				}
			} catch {
			}
		};

		window.addEventListener('storage', handleStorage);

		return () => {
			window.removeEventListener('storage', handleStorage);
			if (channel) {
				channel.onmessage = null;
				channel.close();
				if (this.channel === channel) {
					this.channel = null;
				}
			}
		};
	}

	async hydrate(): Promise<User | null> {
		if (this.initialized) {
			return this.user;
		}
		if (this.hydratePromise) {
			return this.hydratePromise;
		}

		const epoch = this.authEpoch;
		const controller = new AbortController();
		this.hydrateController = controller;
		this.loading = true;
		this.deactivatedOnHydrate = false;

		this.hydratePromise = fetchCurrentUser({ suppressErrorHandler: true })
			.then((currentUser) => {
				if (controller.signal.aborted || epoch !== this.authEpoch) {
					return this.user;
				}
				this.user = currentUser;
				return currentUser;
			})
			.catch((error) => {
				if (controller.signal.aborted || epoch !== this.authEpoch) {
					return this.user;
				}
				if (isApiError(error) && error.status === 403 && error.code === 'account_deactivated') {
					this.deactivatedOnHydrate = true;
				}
				this.user = null;
				return null;
			})
			.finally(() => {
				if (this.hydrateController === controller) {
					this.hydrateController = null;
				}
				if (epoch === this.authEpoch) {
					this.initialized = true;
					this.loading = false;
					this.hydratePromise = null;
				}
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
				this.invalidatePending();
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
			this.invalidatePending();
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
			try {
				await apiLogout();
			} catch (error) {
				if (!(isApiError(error) && error.status === 401)) {
					throw error;
				}
			}

			this.invalidatePending();
			this.user = null;
			this.deactivatedOnHydrate = false;
			this.initialized = true;
			this.broadcastSignedOut();
		} finally {
			this.loading = false;
		}
	}

	async refreshUser(options?: { throwOnError?: boolean }): Promise<User | null> {
		this.refreshController?.abort();
		const controller = new AbortController();
		this.refreshController = controller;
		const epoch = this.authEpoch;

		try {
			const currentUser = await fetchCurrentUser({ suppressErrorHandler: true });
			if (controller.signal.aborted || epoch !== this.authEpoch) {
				return this.user;
			}
			this.user = currentUser;
			this.deactivatedOnHydrate = false;
			this.initialized = true;
			return currentUser;
		} catch (error) {
			if (controller.signal.aborted || epoch !== this.authEpoch) {
				return this.user;
			}
			if (
				isApiError(error) &&
				(error.status === 401 || (error.status === 403 && error.code === 'account_deactivated'))
			) {
				this.user = null;
				if (error.status === 403 && error.code === 'account_deactivated') {
					this.loginNotice = 'deactivated';
				}
			}
			if (options?.throwOnError) {
				throw error;
			}
			return this.user;
		} finally {
			if (this.refreshController === controller) {
				this.refreshController = null;
			}
		}
	}

	setUser(nextUser: User): void {
		this.invalidatePending();
		this.user = nextUser;
		this.deactivatedOnHydrate = false;
		this.initialized = true;
	}

	consumeDeactivatedOnHydrate(): boolean {
		const value = this.deactivatedOnHydrate;
		this.deactivatedOnHydrate = false;
		return value;
	}

	setLoginNotice(notice: LoginNotice | null): void {
		this.loginNotice = notice;
	}

	consumeLoginNotice(): LoginNotice | null {
		const value = this.loginNotice;
		this.loginNotice = null;
		return value;
	}

	clear(options?: { broadcast?: boolean }): void {
		this.invalidatePending();
		this.user = null;
		this.deactivatedOnHydrate = false;
		this.initialized = true;
		if (options?.broadcast ?? true) {
			this.broadcastSignedOut();
		}
	}
}

export const auth = new AuthStore();
