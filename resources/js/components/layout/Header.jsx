import { useState, useRef, useEffect } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import {
    Search, ShoppingCart, Menu, X, User, ChevronDown, Globe,
} from 'lucide-react';
import clsx from 'clsx';
import ThemeToggle from '@/components/ui/ThemeToggle';
import useCartStore from '@/stores/useCartStore';
import useAuthStore from '@/stores/useAuthStore';
import useUIStore from '@/stores/useUIStore';
import useDebounce from '@/hooks/useDebounce';
import { LANGUAGES } from '@/utils/constants';

export default function Header() {
    const { t, i18n } = useTranslation();
    const navigate = useNavigate();
    const [searchQuery, setSearchQuery] = useState('');
    const [isLangOpen, setIsLangOpen] = useState(false);
    const [isUserMenuOpen, setIsUserMenuOpen] = useState(false);
    const langRef = useRef(null);
    const userMenuRef = useRef(null);
    const debouncedSearch = useDebounce(searchQuery, 300);

    const itemCount = useCartStore((s) => s.getItemCount());
    const { isAuthenticated, user } = useAuthStore();
    const { openMobileMenu, openCartDrawer } = useUIStore();

    // Close dropdowns on outside click
    useEffect(() => {
        const handler = (e) => {
            if (langRef.current && !langRef.current.contains(e.target)) setIsLangOpen(false);
            if (userMenuRef.current && !userMenuRef.current.contains(e.target)) setIsUserMenuOpen(false);
        };
        document.addEventListener('mousedown', handler);
        return () => document.removeEventListener('mousedown', handler);
    }, []);

    const handleSearch = (e) => {
        e.preventDefault();
        if (searchQuery.trim()) {
            navigate(`/search?q=${encodeURIComponent(searchQuery.trim())}`);
        }
    };

    const changeLanguage = (code) => {
        i18n.changeLanguage(code);
        setIsLangOpen(false);
    };

    const currentLang = LANGUAGES.find((l) => l.code === i18n.language) || LANGUAGES[0];

    return (
        <header className="sticky top-0 z-40 w-full">
            {/* Top Bar */}
            <div className="bg-surface-900 dark:bg-surface-950 text-surface-300 text-xs py-1.5">
                <div className="max-w-7xl mx-auto px-4 flex justify-between items-center">
                    <span>📞 Hotline: 1900-xxxx | ✉️ support@elecweb.vn</span>
                    <div className="hidden sm:flex items-center gap-4">
                        <Link to="/rfq" className="hover:text-white transition-colors">
                            {t('nav.rfq')}
                        </Link>
                        <Link to="/orders" className="hover:text-white transition-colors">
                            {t('nav.orders')}
                        </Link>
                    </div>
                </div>
            </div>

            {/* Main Navigation */}
            <div className="glass border-b border-surface-200/50 dark:border-surface-700/50">
                <div className="max-w-7xl mx-auto px-4">
                    <div className="flex items-center justify-between h-16 gap-4">
                        {/* Mobile menu */}
                        <button
                            className="lg:hidden p-2 rounded-lg text-surface-600 hover:bg-surface-100 dark:text-surface-400 dark:hover:bg-surface-800 transition-colors"
                            onClick={openMobileMenu}
                        >
                            <Menu className="w-5 h-5" />
                        </button>

                        {/* Logo */}
                        <Link to="/" className="flex items-center gap-2 shrink-0">
                            <div className="w-8 h-8 rounded-lg gradient-brand flex items-center justify-center">
                                <span className="text-white font-bold text-sm">E</span>
                            </div>
                            <span className="text-xl font-bold gradient-text hidden sm:block">
                                ElecWeb
                            </span>
                        </Link>

                        {/* Search Bar */}
                        <form
                            onSubmit={handleSearch}
                            className="hidden md:flex flex-1 max-w-xl"
                        >
                            <div className="relative w-full group">
                                <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-surface-400 group-focus-within:text-brand-500 transition-colors" />
                                <input
                                    type="text"
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                    placeholder={t('hero.searchPlaceholder')}
                                    className="w-full pl-10 pr-4 py-2.5 rounded-xl border border-surface-200 bg-surface-50 text-sm
                                        focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-brand-500 focus:bg-white
                                        dark:bg-surface-800 dark:border-surface-700 dark:text-surface-100 dark:focus:bg-surface-800
                                        transition-all duration-200"
                                />
                            </div>
                        </form>

                        {/* Right Actions */}
                        <div className="flex items-center gap-2">
                            {/* Theme Toggle */}
                            <div className="hidden lg:block">
                                <ThemeToggle />
                            </div>

                            {/* Language Switcher */}
                            <div className="relative" ref={langRef}>
                                <button
                                    onClick={() => setIsLangOpen(!isLangOpen)}
                                    className="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-sm text-surface-600 hover:bg-surface-100 dark:text-surface-400 dark:hover:bg-surface-800 transition-colors"
                                >
                                    <Globe className="w-4 h-4" />
                                    <span className="hidden sm:inline">{currentLang.flag}</span>
                                    <ChevronDown className="w-3 h-3" />
                                </button>
                                {isLangOpen && (
                                    <div className="absolute right-0 mt-2 w-40 rounded-xl bg-white dark:bg-surface-800 shadow-lg border border-surface-200 dark:border-surface-700 py-1 animate-fade-in">
                                        {LANGUAGES.map((lang) => (
                                            <button
                                                key={lang.code}
                                                onClick={() => changeLanguage(lang.code)}
                                                className={clsx(
                                                    'w-full flex items-center gap-2 px-3 py-2 text-sm hover:bg-surface-50 dark:hover:bg-surface-700 transition-colors',
                                                    i18n.language === lang.code && 'text-brand-600 font-medium',
                                                )}
                                            >
                                                <span>{lang.flag}</span>
                                                <span>{lang.label}</span>
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>

                            {/* User Menu */}
                            <div className="relative" ref={userMenuRef}>
                                {isAuthenticated ? (
                                    <>
                                        <button
                                            onClick={() => setIsUserMenuOpen(!isUserMenuOpen)}
                                            className="flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-sm text-surface-600 hover:bg-surface-100 dark:text-surface-400 dark:hover:bg-surface-800 transition-colors"
                                        >
                                            <div className="w-7 h-7 rounded-full bg-brand-100 dark:bg-brand-900 flex items-center justify-center">
                                                <User className="w-4 h-4 text-brand-600 dark:text-brand-400" />
                                            </div>
                                            <span className="hidden lg:inline max-w-[100px] truncate">
                                                {user?.name || 'User'}
                                            </span>
                                            <ChevronDown className="w-3 h-3" />
                                        </button>
                                        {isUserMenuOpen && (
                                            <div className="absolute right-0 mt-2 w-48 rounded-xl bg-white dark:bg-surface-800 shadow-lg border border-surface-200 dark:border-surface-700 py-1 animate-fade-in">
                                                <Link
                                                    to="/account"
                                                    className="block px-4 py-2 text-sm text-surface-700 dark:text-surface-300 hover:bg-surface-50 dark:hover:bg-surface-700"
                                                    onClick={() => setIsUserMenuOpen(false)}
                                                >
                                                    {t('nav.myAccount')}
                                                </Link>
                                                <Link
                                                    to="/orders"
                                                    className="block px-4 py-2 text-sm text-surface-700 dark:text-surface-300 hover:bg-surface-50 dark:hover:bg-surface-700"
                                                    onClick={() => setIsUserMenuOpen(false)}
                                                >
                                                    {t('nav.orders')}
                                                </Link>
                                                <hr className="my-1 border-surface-200 dark:border-surface-700" />
                                                <button
                                                    onClick={() => {
                                                        useAuthStore.getState().logout();
                                                        setIsUserMenuOpen(false);
                                                    }}
                                                    className="w-full text-left px-4 py-2 text-sm text-danger-600 hover:bg-danger-50 dark:hover:bg-danger-500/10"
                                                >
                                                    {t('nav.logout')}
                                                </button>
                                            </div>
                                        )}
                                    </>
                                ) : (
                                    <Link
                                        to="/login"
                                        className="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm text-surface-600 hover:bg-surface-100 dark:text-surface-400 dark:hover:bg-surface-800 transition-colors"
                                    >
                                        <User className="w-4 h-4" />
                                        <span className="hidden sm:inline">{t('nav.login')}</span>
                                    </Link>
                                )}
                            </div>

                            {/* Cart */}
                            <button
                                onClick={openCartDrawer}
                                className="relative p-2 rounded-lg text-surface-600 hover:bg-surface-100 dark:text-surface-400 dark:hover:bg-surface-800 transition-colors"
                            >
                                <ShoppingCart className="w-5 h-5" />
                                {itemCount > 0 && (
                                    <span className="absolute -top-0.5 -right-0.5 w-5 h-5 flex items-center justify-center text-[10px] font-bold text-white bg-brand-600 rounded-full animate-fade-in">
                                        {itemCount > 99 ? '99+' : itemCount}
                                    </span>
                                )}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            {/* Category Navigation Bar */}
            <nav className="hidden lg:block bg-white/90 dark:bg-surface-900/90 backdrop-blur-sm border-b border-surface-100 dark:border-surface-800">
                <div className="max-w-7xl mx-auto px-4">
                    <ul className="flex items-center gap-1 h-10 text-sm">
                        {['capacitors', 'resistors', 'inductors', 'semiconductors', 'connectors', 'ics', 'sensors'].map(
                            (cat) => (
                                <li key={cat}>
                                    <Link
                                        to={`/category/${cat}`}
                                        className="px-3 py-1.5 rounded-lg text-surface-600 hover:text-brand-600 hover:bg-brand-50 dark:text-surface-400 dark:hover:text-brand-400 dark:hover:bg-brand-950 transition-colors"
                                    >
                                        {t(`categories.${cat}`)}
                                    </Link>
                                </li>
                            ),
                        )}
                        <li>
                            <Link
                                to="/categories"
                                className="px-3 py-1.5 rounded-lg text-brand-600 dark:text-brand-400 font-medium hover:bg-brand-50 dark:hover:bg-brand-950 transition-colors"
                            >
                                {t('common.viewAll')} →
                            </Link>
                        </li>
                    </ul>
                </div>
            </nav>
        </header>
    );
}
