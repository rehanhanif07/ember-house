/** Country wording, shared by the server on every page (RESTAURANT_COUNTRY). */
export type Region = {
    postcode: string;
    postcodes: string;
    city: string;
    phoneExample: string;
    streetExample: string;
    postcodeExample: string;
    areasExample: string;
};

let current: Region = {
    postcode: 'Postcode',
    postcodes: 'postcodes',
    city: 'Town or city',
    phoneExample: '07700 900123',
    streetExample: '12 High Street',
    postcodeExample: 'SE1 7PB',
    areasExample: 'SE1, SE11, SW8',
};

export function setRegion(region: Region | undefined): void {
    if (region) {
        current = region;
    }
}

/** "Postcode" or "ZIP code", example numbers and addresses for this country. */
export function region(): Region {
    return current;
}
