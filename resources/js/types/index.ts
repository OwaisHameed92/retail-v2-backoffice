import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** Not built yet: shown muted with a "Soon" badge and not linked. */
    soon?: boolean;
}

export type CompanyStatus = 'trial' | 'active' | 'overdue' | 'suspended' | 'cancelled';

export type CompanyRole = 'owner' | 'manager' | 'accountant' | 'staff';

export type Ability =
    | 'dashboard.view'
    | 'sales.view'
    | 'catalogue.view'
    | 'catalogue.manage'
    | 'prices.manage'
    | 'promotions.manage'
    | 'stock.view'
    | 'stock.manage'
    | 'customers.view'
    | 'customers.manage'
    | 'reports.view'
    | 'settings.manage'
    | 'users.manage'
    | 'billing.view'
    | 'billing.manage'
    | 'sync.manage'
    | 'staff.manage'
    | 'suppliers.manage'
    | 'cash.view'
    | 'staff.view'
    | 'purchasing.view'
    | 'purchasing.manage'
    | 'transfers.view'
    | 'accounts.view'
    | 'news.view'
    | 'news.manage'
    | 'compliance.view'
    | 'compliance.manage'
    | 'calendar.manage'
    | 'pharmacy.view'
    | 'parcels.view'
    | 'privacy.manage'
    | 'accounts.export'
    | 'ai.use'
    | 'labels.print'
    | 'store.manage'
    | 'orders.online'
    | 'salon.manage'
    | 'drycleaning.view'
    | 'drycleaning.manage';

/** The company the user is working in (shared by HandleInertiaRequests). */
export interface CurrentCompany {
    id: string;
    name: string;
    status: CompanyStatus;
}

/** A company the user can switch to. */
export interface CompanyOption {
    id: string;
    name: string;
}

/** The instance's country profile (Pakistan plan P0), shared by HandleInertiaRequests from config/country.php. */
export interface CountryProfile {
    code: 'GB' | 'PK';
    name: string;
    /** ISO 4217: "GBP", "PKR". */
    currency: string;
    /** "£", "Rs". */
    currencySymbol: string;
    /** "Rs 1,250" has a space; "£1,250.00" has none. */
    currencySymbolSpace: boolean;
    displayDecimals: number;
    /** "thousands" (1,234,567) or "lakh" (12,34,567). */
    grouping: 'thousands' | 'lakh';
    numberLocale: string;
    dateLocale: string;
    /** "Europe/London", "Asia/Karachi". */
    timezone: string;
    /** "VAT", "GST". */
    taxName: string;
    /** Keyed by the column they live in: GB VAT number, Companies House; PK STRN (`vatNumber`), NTN (`companyNumber`). */
    taxIds: Record<string, { label: string; example: string }>;
    address: { postcodeLabel: string; postcodeRequired: boolean; postcodeExample: string; cityRequired: boolean };
    phoneExample: string;
    billingCollection: 'gocardless' | 'manual';
    features: { vatReturn: boolean; fbr: boolean } & Record<string, boolean>;
    /** Pakistan plan P5: the methods staff record by hand, sent only where fees are collected by hand (PK). */
    manualMethods?: string[];
    /** Pakistan plan P9: UK sample places in examples and what replaces them ("Leeds" → "Lahore"), sent only off GB. */
    samplePlaces?: Record<string, string>;
    /** Pak POS pack: the till age rules the pickers offer (PK `none`, `over18`), sent only where the profile limits them. */
    ageRules?: string[];
    /** Pak POS pack: whole digits of a product price (PK 7: up to 9,999,999.99), sent only where the profile sets them. */
    priceDigits?: number;
    /** Pak POS pack: our own seller ids' names on invoices (PK: companyNumber SECP, vatNumber NTN), sent only off GB. */
    sellerIds?: Record<string, string>;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    company: CurrentCompany | null;
    companies: CompanyOption[];
    companyRole: CompanyRole | null;
    abilities: Ability[];
    /** D3: shop types that hide options (a business of dry cleaners only hides retail-only product options). */
    shopType?: { dryCleanerOnly: boolean };
    country: CountryProfile;
    /** Online store OS-4: new online orders for the sidebar count; null when the item is hidden. */
    onlineOrdersNew?: number | null;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}
