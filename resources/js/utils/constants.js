/** Application-wide constants */

export const APP_NAME = 'ElecWeb';

export const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000/api/v1';

export const LANGUAGES = [
    { code: 'vi', label: 'Tiếng Việt', flag: '🇻🇳' },
    { code: 'en', label: 'English', flag: '🇬🇧' },
];

export const DEFAULT_LANGUAGE = 'vi';

export const CURRENCY = {
    code: 'VND',
    symbol: '₫',
    locale: 'vi-VN',
};

export const PAGINATION = {
    DEFAULT_PAGE_SIZE: 20,
    PAGE_SIZE_OPTIONS: [10, 20, 50, 100],
};

export const STOCK_STATUS = {
    IN_STOCK: 'in_stock',
    LOW_STOCK: 'low_stock',
    OUT_OF_STOCK: 'out_of_stock',
    ON_ORDER: 'on_order',
};

export const ORDER_STATUS = {
    PENDING: 'pending',
    CONFIRMED: 'confirmed',
    PROCESSING: 'processing',
    SHIPPED: 'shipped',
    DELIVERED: 'delivered',
    CANCELLED: 'cancelled',
};

export const RFQ_STATUS = {
    PENDING: 'pending',
    QUOTED: 'quoted',
    ACCEPTED: 'accepted',
    REJECTED: 'rejected',
    EXPIRED: 'expired',
};

export const USER_ROLES = {
    CUSTOMER: 'customer',
    ENGINEER: 'engineer',
    PURCHASING: 'purchasing',
    ADMIN: 'admin',
};

/** Breakpoints matching TailwindCSS defaults */
export const BREAKPOINTS = {
    sm: 640,
    md: 768,
    lg: 1024,
    xl: 1280,
    '2xl': 1536,
};

/** Electronics component categories */
export const CATEGORIES = [
    { slug: 'capacitors', icon: 'Zap', nameKey: 'categories.capacitors' },
    { slug: 'resistors', icon: 'Minus', nameKey: 'categories.resistors' },
    { slug: 'inductors', icon: 'RotateCcw', nameKey: 'categories.inductors' },
    { slug: 'semiconductors', icon: 'Cpu', nameKey: 'categories.semiconductors' },
    { slug: 'connectors', icon: 'Cable', nameKey: 'categories.connectors' },
    { slug: 'ics', icon: 'Microchip', nameKey: 'categories.ics' },
    { slug: 'sensors', icon: 'Thermometer', nameKey: 'categories.sensors' },
    { slug: 'displays', icon: 'Monitor', nameKey: 'categories.displays' },
    { slug: 'power-supplies', icon: 'Battery', nameKey: 'categories.powerSupplies' },
    { slug: 'pcb', icon: 'CircuitBoard', nameKey: 'categories.pcb' },
];
