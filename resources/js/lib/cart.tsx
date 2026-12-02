import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useState,
} from 'react';
import type { ReactNode } from 'react';
import type { OrderTime } from '@/lib/menu';

export type CartLine = {
    /** Same dish + same choices + same note = same line. */
    key: string;
    dishId: number;
    slug: string;
    name: string;
    image: string | null;
    /** Price of one, options included. Re-checked by the server at checkout. */
    unit: number;
    qty: number;
    choiceIds: number[];
    note: string;
    detail: string;
};

export type FulfilmentMode = 'delivery' | 'pickup';

type CartState = {
    lines: CartLine[];
    mode: FulfilmentMode;
};

type CartContextValue = CartState & {
    /** False until the saved bag has been read in the browser. */
    ready: boolean;
    count: number;
    subtotal: number;
    orderTime: OrderTime;
    setOrderTime: (time: OrderTime) => void;
    setMode: (mode: FulfilmentMode) => void;
    add: (line: Omit<CartLine, 'key'>) => void;
    changeQty: (key: string, delta: number) => void;
    clear: () => void;
};

const STORAGE_KEY = 'ember-house.cart';
const MAX_QTY = 20;

const CartContext = createContext<CartContextValue | null>(null);

function readStored(): CartState {
    const empty: CartState = { lines: [], mode: 'delivery' };

    if (typeof window === 'undefined') {
        return empty;
    }

    try {
        const parsed = JSON.parse(
            window.localStorage.getItem(STORAGE_KEY) ?? 'null',
        );

        if (parsed && Array.isArray(parsed.lines)) {
            return {
                lines: parsed.lines,
                mode: parsed.mode === 'pickup' ? 'pickup' : 'delivery',
            };
        }
    } catch {
        // A damaged entry just means an empty bag.
    }

    return empty;
}

export function lineKey(
    dishId: number,
    choiceIds: number[],
    note: string,
): string {
    return `${dishId}|${[...choiceIds].sort((a, b) => a - b).join(',')}|${note.trim()}`;
}

export function CartProvider({ children }: { children: ReactNode }) {
    // Start empty on every render that could happen on the server, then load the saved bag
    // once in the browser. Reading it during the first render would not match the server HTML.
    const [state, setState] = useState<CartState>({
        lines: [],
        mode: 'delivery',
    });
    const [ready, setReady] = useState(false);
    const [orderTime, setOrderTime] = useState<OrderTime>(null);

    useEffect(() => {
        setState(readStored());
        setReady(true);
    }, []);

    useEffect(() => {
        if (ready) {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
        }
    }, [state, ready]);

    // Keep tabs in step with each other.
    useEffect(() => {
        const onStorage = (event: StorageEvent) => {
            if (event.key === STORAGE_KEY) {
                setState(readStored());
            }
        };

        window.addEventListener('storage', onStorage);

        return () => window.removeEventListener('storage', onStorage);
    }, []);

    const add = useCallback((line: Omit<CartLine, 'key'>) => {
        const key = lineKey(line.dishId, line.choiceIds, line.note);

        setState((s) => {
            const existing = s.lines.find((l) => l.key === key);
            const lines = existing
                ? s.lines.map((l) =>
                      l.key === key
                          ? { ...l, qty: Math.min(MAX_QTY, l.qty + line.qty) }
                          : l,
                  )
                : [...s.lines, { ...line, key }];

            return { ...s, lines };
        });
    }, []);

    const changeQty = useCallback((key: string, delta: number) => {
        setState((s) => ({
            ...s,
            lines: s.lines.flatMap((l) => {
                if (l.key !== key) {
                    return [l];
                }

                const qty = Math.min(MAX_QTY, l.qty + delta);

                return qty > 0 ? [{ ...l, qty }] : [];
            }),
        }));
    }, []);

    const setMode = useCallback(
        (mode: FulfilmentMode) => setState((s) => ({ ...s, mode })),
        [],
    );
    const clear = useCallback(() => setState((s) => ({ ...s, lines: [] })), []);

    const value = useMemo<CartContextValue>(() => {
        const count = state.lines.reduce((n, l) => n + l.qty, 0);
        const subtotal =
            Math.round(
                state.lines.reduce((n, l) => n + l.unit * l.qty, 0) * 100,
            ) / 100;

        return {
            ...state,
            ready,
            count,
            subtotal,
            orderTime,
            setOrderTime,
            setMode,
            add,
            changeQty,
            clear,
        };
    }, [state, ready, orderTime, setMode, add, changeQty, clear]);

    return (
        <CartContext.Provider value={value}>{children}</CartContext.Provider>
    );
}

export function useCart(): CartContextValue {
    const cart = useContext(CartContext);

    if (!cart) {
        throw new Error('useCart must be used inside <CartProvider>.');
    }

    return cart;
}
