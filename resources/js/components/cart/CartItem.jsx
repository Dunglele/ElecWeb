import { Minus, Plus, Trash2 } from 'lucide-react';
import useCartStore from '@/stores/useCartStore';
import { formatPrice } from '@/utils/formatters';

export default function CartItem({ item }) {
    const { updateQuantity, removeItem } = useCartStore();
    const { product, quantity } = item;

    return (
        <div className="flex gap-3 p-3 rounded-xl bg-surface-50 dark:bg-surface-800/50">
            <div className="w-16 h-16 rounded-lg bg-white dark:bg-surface-700 flex items-center justify-center shrink-0 overflow-hidden">
                {product.image ? <img src={product.image} alt={product.partNumber} className="w-full h-full object-contain p-1" /> : <span className="text-xs text-surface-400">{product.partNumber?.slice(0, 4)}</span>}
            </div>
            <div className="flex-1 min-w-0">
                <p className="text-sm font-semibold text-surface-900 dark:text-surface-100 truncate">{product.partNumber}</p>
                <p className="text-xs text-surface-500">{product.manufacturer}</p>
                <p className="text-sm font-bold text-brand-600 dark:text-brand-400 mt-1">{formatPrice(product.price)}</p>
            </div>
            <div className="flex flex-col items-end justify-between">
                <button onClick={() => removeItem(product.id)} className="p-1 rounded text-surface-400 hover:text-danger-500 transition-colors"><Trash2 className="w-3.5 h-3.5" /></button>
                <div className="flex items-center gap-1">
                    <button onClick={() => updateQuantity(product.id, quantity - 1)} className="w-6 h-6 rounded bg-surface-200 dark:bg-surface-700 flex items-center justify-center text-surface-600 dark:text-surface-300 hover:bg-surface-300 dark:hover:bg-surface-600 transition-colors"><Minus className="w-3 h-3" /></button>
                    <span className="w-8 text-center text-sm font-medium text-surface-900 dark:text-surface-100">{quantity}</span>
                    <button onClick={() => updateQuantity(product.id, quantity + 1)} className="w-6 h-6 rounded bg-surface-200 dark:bg-surface-700 flex items-center justify-center text-surface-600 dark:text-surface-300 hover:bg-surface-300 dark:hover:bg-surface-600 transition-colors"><Plus className="w-3 h-3" /></button>
                </div>
            </div>
        </div>
    );
}
