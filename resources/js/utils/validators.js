/**
 * Common validation rules for react-hook-form
 */

export const emailRules = {
    required: 'Email is required',
    pattern: {
        value: /^[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}$/i,
        message: 'Invalid email address',
    },
};

export const passwordRules = {
    required: 'Password is required',
    minLength: {
        value: 8,
        message: 'Password must be at least 8 characters',
    },
};

export const phoneRules = {
    pattern: {
        value: /^(\+84|0)[0-9]{9,10}$/,
        message: 'Invalid phone number',
    },
};

export const requiredRule = (fieldName) => ({
    required: `${fieldName} is required`,
});

export const minLengthRule = (fieldName, min) => ({
    minLength: {
        value: min,
        message: `${fieldName} must be at least ${min} characters`,
    },
});

export const maxLengthRule = (fieldName, max) => ({
    maxLength: {
        value: max,
        message: `${fieldName} must be at most ${max} characters`,
    },
});

export const positiveNumberRule = (fieldName) => ({
    min: {
        value: 1,
        message: `${fieldName} must be a positive number`,
    },
    valueAsNumber: true,
});
