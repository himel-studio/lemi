import { z } from 'zod';

const emailSchema = z
	.string()
	.trim()
	.min(1, 'Email is required.')
	.max(255, 'Email must be 255 characters or fewer.')
	.pipe(z.email('Enter a valid email address.'));

const newPasswordSchema = z.string().superRefine((value, ctx) => {
	if (value.length === 0) {
		ctx.addIssue({
			code: 'custom',
			message: 'Password is required.'
		});
		return;
	}

	if (value.length < 12) {
		ctx.addIssue({
			code: 'custom',
			message: 'Password must be at least 12 characters.'
		});
		return;
	}

	if (value.length > 128) {
		ctx.addIssue({
			code: 'custom',
			message: 'Password must be 128 characters or fewer.'
		});
		return;
	}

	if (!/\p{Ll}/u.test(value) || !/\p{Lu}/u.test(value)) {
		ctx.addIssue({
			code: 'custom',
			message: 'Password must include upper and lower case letters.'
		});
		return;
	}

	if (!/\p{N}/u.test(value)) {
		ctx.addIssue({
			code: 'custom',
			message: 'Password must include at least one number.'
		});
	}
});

const totpCodeSchema = z.string().superRefine((value, ctx) => {
	const normalized = value.replace(/\s+/g, '');
	if (normalized.length === 0) {
		ctx.addIssue({
			code: 'custom',
			message: 'Authentication code is required.'
		});
		return;
	}

	if (!/^\d{6}$/.test(normalized)) {
		ctx.addIssue({
			code: 'custom',
			message: 'Enter a 6-digit authentication code.'
		});
	}
});

export const loginSchema = z.object({
	email: emailSchema,
	password: z.string().min(1, 'Password is required.'),
	remember: z.boolean()
});

export const forgotPasswordSchema = z.object({
	email: emailSchema
});

export const resetPasswordSchema = z
	.object({
		email: emailSchema,
		password: newPasswordSchema,
		password_confirmation: z.string().min(1, 'Confirm your password.')
	})
	.superRefine((data, ctx) => {
		if (data.password_confirmation.length > 0 && data.password !== data.password_confirmation) {
			ctx.addIssue({
				code: 'custom',
				path: ['password_confirmation'],
				message: 'Passwords do not match.'
			});
		}
	});

export const acceptInvitationSchema = z
	.object({
		name: z
			.string()
			.trim()
			.min(1, 'Name is required.')
			.max(255, 'Name must be 255 characters or fewer.'),
		password: newPasswordSchema,
		password_confirmation: z.string().min(1, 'Confirm your password.')
	})
	.superRefine((data, ctx) => {
		if (data.password_confirmation.length > 0 && data.password !== data.password_confirmation) {
			ctx.addIssue({
				code: 'custom',
				path: ['password_confirmation'],
				message: 'Passwords do not match.'
			});
		}
	});

export const twoFactorChallengeSchema = z
	.object({
		mode: z.enum(['code', 'recovery_code']),
		code: z.string(),
		recovery_code: z.string()
	})
	.superRefine((data, ctx) => {
		if (data.mode === 'code') {
			const normalized = data.code.replace(/\s+/g, '');
			if (normalized.length === 0) {
				ctx.addIssue({
					code: 'custom',
					path: ['code'],
					message: 'Authentication code is required.'
				});
			} else if (!/^\d{6}$/.test(normalized)) {
				ctx.addIssue({
					code: 'custom',
					path: ['code'],
					message: 'Enter a 6-digit authentication code.'
				});
			}
			return;
		}

		if (data.recovery_code.trim().length === 0) {
			ctx.addIssue({
				code: 'custom',
				path: ['recovery_code'],
				message: 'Recovery code is required.'
			});
		}
	});

export const confirmPasswordSchema = z.object({
	password: z.string().min(1, 'Current password is required.')
});

export const changePasswordSchema = z
	.object({
		current_password: z.string().min(1, 'Current password is required.'),
		password: newPasswordSchema,
		password_confirmation: z.string().min(1, 'Confirm your password.')
	})
	.superRefine((data, ctx) => {
		if (data.password_confirmation.length > 0 && data.password !== data.password_confirmation) {
			ctx.addIssue({
				code: 'custom',
				path: ['password_confirmation'],
				message: 'Passwords do not match.'
			});
		}
	});

export const confirmTwoFactorSchema = z.object({
	code: totpCodeSchema
});

export const inviteUserSchema = z.object({
	name: z.string().trim().max(255, 'Name must be 255 characters or fewer.'),
	email: emailSchema,
	role: z.enum(['user', 'staff', 'admin'], {
		error: 'Select a valid role.'
	})
});

export type LoginFormValues = z.infer<typeof loginSchema>;
export type ForgotPasswordFormValues = z.infer<typeof forgotPasswordSchema>;
export type ResetPasswordFormValues = z.infer<typeof resetPasswordSchema>;
export type AcceptInvitationFormValues = z.infer<typeof acceptInvitationSchema>;
export type TwoFactorChallengeFormValues = z.infer<typeof twoFactorChallengeSchema>;
export type ConfirmPasswordFormValues = z.infer<typeof confirmPasswordSchema>;
export type ChangePasswordFormValues = z.infer<typeof changePasswordSchema>;
export type ConfirmTwoFactorFormValues = z.infer<typeof confirmTwoFactorSchema>;
export type InviteUserFormValues = z.infer<typeof inviteUserSchema>;
