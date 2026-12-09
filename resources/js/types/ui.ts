/** A message flashed by the server, shown as a toast. */
export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};
