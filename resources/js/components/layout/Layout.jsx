import { Outlet } from 'react-router-dom';
import Header from './Header';
import Footer from './Footer';
import MobileMenu from './MobileMenu';
import CartDrawer from '@/components/cart/CartDrawer';
import ToastContainer from '@/components/ui/Toast';

export default function Layout() {
    return (
        <div className="min-h-screen flex flex-col">
            <Header />
            <MobileMenu />
            <CartDrawer />
            <main className="flex-1">
                <Outlet />
            </main>
            <Footer />
            <ToastContainer />
        </div>
    );
}
