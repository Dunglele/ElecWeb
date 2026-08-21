import { create } from 'zustand';
import { persist } from 'zustand/middleware';

const useCartStore = create(
    persist(
        (set, get) => ({
            items: [],

            /** Computed: total number of items */
            get totalItems() {
                return get().items.reduce((sum, item) => sum + item.quantity, 0);
            },

            /** Computed: subtotal price */
            get subtotal() {
                return get().items.reduce((sum, item) => {
                    const price = getUnitPrice(item);
                    return sum + price * item.quantity;
                }, 0);
            },

            addItem: (product, quantity = 1) => {
                set((state) => {
                    const existing = state.items.find((i) => i.product.id === product.id);
                    if (existing) {
                        return {
                            items: state.items.map((i) =>
                                i.product.id === product.id
                                    ? { ...i, quantity: i.quantity + quantity }
                                    : i,
                            ),
                        };
                    }
                    return { items: [...state.items, { product, quantity }] };
                });
            },

            removeItem: (productId) => {
                set((state) => ({
                    items: state.items.filter((i) => i.product.id !== productId),
                }));
            },

            updateQuantity: (productId, quantity) => {
                if (quantity <= 0) {
                    get().removeItem(productId);
                    return;
                }
                set((state) => ({
                    items: state.items.map((i) =>
                        i.product.id === productId ? { ...i, quantity } : i,
                    ),
                }));
            },

            clearCart: () => set({ items: [] }),

            getItemCount: () => {
                return get().items.reduce((sum, item) => sum + item.quantity, 0);
            },

            getSubtotal: () => {
                return get().items.reduce((sum, item) => {
                    const price = getUnitPrice(item);
                    return sum + price * item.quantity;
                }, 0);
            },
        }),
        {
            name: 'elecweb-cart',
        },
    ),
);

/**
 * Get unit price based on quantity (tier pricing)
 */
function getUnitPrice(item) {
    const { product, quantity } = item;
    if (product.priceBreaks && product.priceBreaks.length > 0) {
        const sortedBreaks = [...product.priceBreaks].sort((a, b) => b.minQty - a.minQty);
        const tier = sortedBreaks.find((b) => quantity >= b.minQty);
        return tier ? tier.unitPrice : product.price;
    }
    return product.price || 0;
}

export default useCartStore;
