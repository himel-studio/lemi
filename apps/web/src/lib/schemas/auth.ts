import * as v from 'valibot';

const emailSchema = v.pipe(
	v.string(),
	v.trim(),
	v.nonEmpty('Email is required.'),
	v.maxLength(255, 'Email must be 255 characters or fewer.'),
	v.email('Enter a valid email address.')
);

const newPasswordSchema = v.pipe(
	v.string(),
	v.nonEmpty('Password is required.'),
	v.minLength(12, 'Password must be at least 12 characters.'),
	v.maxLength(128, 'Password must be 128 characters or fewer.'),
	v.check(
		(val) => /\p{Ll}/u.test(val) && /\p{Lu}/u.test(val),
		'Password must include upper and lower case letters.'
	),
	v.check((val) => /\p{N}/u.test(val), 'Password must include at least one number.')
);

const totpCodeSchema = v.pipe(
	v.string(),
	v.transform((val) => val.replace(/\s+/g, '')),
	v.nonEmpty('Authentication code is required.'),
	v.regex(/^\d{6}$/, 'Enter a 6-digit authentication code.')
);

export const loginSchema = v.object({
	email: emailSchema,
	password: v.pipe(v.string(), v.nonEmpty('Password is required.')),
	remember: v.optional(v.boolean(), false)
});

export const forgotPasswordSchema = v.object({
	email: emailSchema
});

export const resetPasswordSchema = v.pipe(
	v.object({
		email: emailSchema,
		password: newPasswordSchema,
		password_confirmation: v.pipe(v.string(), v.nonEmpty('Confirm your password.'))
	}),
	v.forward(
		v.partialCheck(
			[['password'], ['password_confirmation']],
			(input) =>
				input.password_confirmation.length === 0 ||
				input.password === input.password_confirmation,
			'Passwords do not match.'
		),
		['password_confirmation']
	)
);

export const acceptInvitationSchema = v.pipe(
	v.object({
		name: v.pipe(
			v.string(),
			v.trim(),
			v.nonEmpty('Name is required.'),
			v.maxLength(255, 'Name must be 255 characters or fewer.')
		),
		password: newPasswordSchema,
		password_confirmation: v.pipe(v.string(), v.nonEmpty('Confirm your password.'))
	}),
	v.forward(
		v.partialCheck(
			[['password'], ['password_confirmation']],
			(input) =>
				input.password_confirmation.length === 0 ||
				input.password === input.password_confirmation,
			'Passwords do not match.'
		),
		['password_confirmation']
	)
);

export const twoFactorCodeSchema = v.object({
	code: totpCodeSchema
});

export const twoFactorRecoverySchema = v.object({
	recovery_code: v.pipe(v.string(), v.trim(), v.nonEmpty('Recovery code is required.'))
});

export const confirmPasswordSchema = v.object({
	password: v.pipe(v.string(), v.nonEmpty('Current password is required.'))
});

export const changePasswordSchema = v.pipe(
	v.object({
		current_password: v.pipe(v.string(), v.nonEmpty('Current password is required.')),
		password: newPasswordSchema,
		password_confirmation: v.pipe(v.string(), v.nonEmpty('Confirm your password.'))
	}),
	v.forward(
		v.partialCheck(
			[['password'], ['password_confirmation']],
			(input) =>
				input.password_confirmation.length === 0 ||
				input.password === input.password_confirmation,
			'Passwords do not match.'
		),
		['password_confirmation']
	)
);

export const confirmTwoFactorSchema = v.object({
	code: totpCodeSchema
});

export const inviteUserSchema = v.object({
	name: v.pipe(v.string(), v.trim(), v.maxLength(255, 'Name must be 255 characters or fewer.')),
	email: emailSchema,
	role: v.picklist(['user', 'staff', 'admin'], 'Select a valid role.')
});

export type LoginFormValues = v.InferOutput<typeof loginSchema>;
export type ForgotPasswordFormValues = v.InferOutput<typeof forgotPasswordSchema>;
export type ResetPasswordFormValues = v.InferOutput<typeof resetPasswordSchema>;
export type AcceptInvitationFormValues = v.InferOutput<typeof acceptInvitationSchema>;
export type TwoFactorCodeFormValues = v.InferOutput<typeof twoFactorCodeSchema>;
export type TwoFactorRecoveryFormValues = v.InferOutput<typeof twoFactorRecoverySchema>;
export type ConfirmPasswordFormValues = v.InferOutput<typeof confirmPasswordSchema>;
export type ChangePasswordFormValues = v.InferOutput<typeof changePasswordSchema>;
export type ConfirmTwoFactorFormValues = v.InferOutput<typeof confirmTwoFactorSchema>;
export type InviteUserFormValues = v.InferOutput<typeof inviteUserSchema>;
