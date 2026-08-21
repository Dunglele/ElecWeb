import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Mail, Phone, MapPin, Send } from 'lucide-react';
import { useState } from 'react';

export default function Footer() {
    const { t } = useTranslation();
    const [email, setEmail] = useState('');
    const year = new Date().getFullYear();

    return (
        <footer className="bg-surface-900 dark:bg-surface-950 text-surface-300">
            {/* Main Footer */}
            <div className="max-w-7xl mx-auto px-4 py-12">
                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-8">
                    {/* About */}
                    <div className="space-y-4">
                        <div className="flex items-center gap-2">
                            <div className="w-8 h-8 rounded-lg gradient-brand flex items-center justify-center">
                                <span className="text-white font-bold text-sm">E</span>
                            </div>
                            <span className="text-xl font-bold text-white">ElecWeb</span>
                        </div>
                        <p className="text-sm leading-relaxed text-surface-400">
                            {t('footer.aboutDesc')}
                        </p>
                        <div className="space-y-2 text-sm">
                            <div className="flex items-center gap-2">
                                <Phone className="w-4 h-4 text-brand-400" />
                                <span>1900-xxxx</span>
                            </div>
                            <div className="flex items-center gap-2">
                                <Mail className="w-4 h-4 text-brand-400" />
                                <span>support@elecweb.vn</span>
                            </div>
                            <div className="flex items-center gap-2">
                                <MapPin className="w-4 h-4 text-brand-400" />
                                <span>TP. Hồ Chí Minh, Việt Nam</span>
                            </div>
                        </div>
                    </div>

                    {/* Quick Links */}
                    <div>
                        <h3 className="text-white font-semibold mb-4">{t('footer.quickLinks')}</h3>
                        <ul className="space-y-2 text-sm">
                            {['capacitors', 'resistors', 'semiconductors', 'connectors', 'ics'].map((cat) => (
                                <li key={cat}>
                                    <Link to={`/category/${cat}`} className="hover:text-brand-400 transition-colors">
                                        {t(`categories.${cat}`)}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>

                    {/* Support */}
                    <div>
                        <h3 className="text-white font-semibold mb-4">{t('footer.support')}</h3>
                        <ul className="space-y-2 text-sm">
                            <li><Link to="/faq" className="hover:text-brand-400 transition-colors">{t('footer.faq')}</Link></li>
                            <li><Link to="/shipping" className="hover:text-brand-400 transition-colors">{t('footer.shippingPolicy')}</Link></li>
                            <li><Link to="/returns" className="hover:text-brand-400 transition-colors">{t('footer.returnPolicy')}</Link></li>
                            <li><Link to="/privacy" className="hover:text-brand-400 transition-colors">{t('footer.privacyPolicy')}</Link></li>
                            <li><Link to="/terms" className="hover:text-brand-400 transition-colors">{t('footer.terms')}</Link></li>
                        </ul>
                    </div>

                    {/* Newsletter */}
                    <div>
                        <h3 className="text-white font-semibold mb-4">{t('footer.newsletter')}</h3>
                        <p className="text-sm text-surface-400 mb-4">
                            Nhận thông tin sản phẩm mới và khuyến mãi
                        </p>
                        <form
                            onSubmit={(e) => { e.preventDefault(); setEmail(''); }}
                            className="flex gap-2"
                        >
                            <input
                                type="email"
                                value={email}
                                onChange={(e) => setEmail(e.target.value)}
                                placeholder={t('footer.newsletterPlaceholder')}
                                className="flex-1 px-3 py-2 rounded-lg bg-surface-800 border border-surface-700 text-sm text-white placeholder:text-surface-500 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-brand-500"
                            />
                            <button
                                type="submit"
                                className="px-3 py-2 rounded-lg bg-brand-600 hover:bg-brand-700 text-white transition-colors"
                            >
                                <Send className="w-4 h-4" />
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            {/* Bottom Bar */}
            <div className="border-t border-surface-800">
                <div className="max-w-7xl mx-auto px-4 py-4 flex flex-col sm:flex-row justify-between items-center gap-2 text-xs text-surface-500">
                    <span>{t('footer.allRights', { year })}</span>
                    <div className="flex items-center gap-4">
                        <span className="text-surface-600">Powered by ElecWeb</span>
                    </div>
                </div>
            </div>
        </footer>
    );
}
