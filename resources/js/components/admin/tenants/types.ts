import { type TenantBillingData } from '@/components/admin/billing/types';
import { type CloudMove, type LocalKeyRecord } from '@/components/admin/cloud-link/types';
import { type HeldEmailRow } from '@/components/admin/emails/types';
import { type BranchLicence, type BranchLimits, type LicenceOptions, type PlanOption, type TenantLicensing } from '@/components/admin/licences/types';
import { type AddedTillFeeOptions } from '@/components/admin/tenants/added-till-fee-field';
import { type WorkshopTenantData } from '@/components/admin/workshop/types';
import { type Paginated } from '@/components/shared/data-table';
import { type ShopHealth, type TillHealth } from '@/components/till-health/types';
import { type CompanyRole, type CompanyStatus } from '@/types';

export interface Option<T extends string = string> {
    value: T;
    label: string;
}

/** Row of the tenant list (TenantData::listRow). */
export interface TenantListRow {
    id: string;
    name: string;
    legalName: string | null;
    status: CompanyStatus;
    branchesCount: number;
    registersCount: number;
    ownerEmail: string | null;
    createdAt: string | null;
}

/** TenantData::company. */
export interface Tenant {
    id: string;
    name: string;
    legalName: string | null;
    vatNumber: string | null;
    /** PK only (TenantData::company sends it where the profile has an STRN). */
    strn?: string | null;
    companyNumber: string | null;
    address: string | null;
    phone: string | null;
    email: string | null;
    contactName: string | null;
    /** Module 1.11: the key's shop details. */
    businessType: string | null;
    businessTypeLabel: string | null;
    town: string | null;
    postcode: string | null;
    ownerName: string | null;
    receiptFooter: string | null;
    notes: string | null;
    status: CompanyStatus;
    trialEndsAt: string | null;
    activatedAt: string | null;
    suspendedAt: string | null;
    suspensionReason: string | null;
    cancelledAt: string | null;
    cancellationReason: string | null;
    createdAt: string | null;
}

export type Nation = 'england' | 'scotland' | 'wales' | 'northernIreland';

export interface TenantRegister {
    id: string;
    code: string;
    name: string;
    isMainTill: boolean;
    isActive: boolean;
    createdAt: string | null;
}

export interface TenantBranch {
    id: string;
    code: string;
    name: string;
    address: string | null;
    phone: string | null;
    vatNumber: string | null;
    town: string | null;
    postcode: string | null;
    receiptFooter: string | null;
    nation: Nation;
    /** Null where the country profile has no nations (PK). */
    nationLabel: string | null;
    licensedHoursJson: string | null;
    isDrsReturnPoint: boolean;
    areaM2: string | null;
    isActive: boolean;
    createdAt: string | null;
    registers: TenantRegister[];
    /** Module 1.11: licence settings with in use / allowed. */
    licence: BranchLicence;
    /** Module 2.1: the branch's sync key (never the key itself). */
    syncKey: BranchSyncKey;
    /** Module 2.7: the shop's and its tills' health (tills by register id), worked out on page load. */
    health: { shop: ShopHealth | null; tills: Record<string, TillHealth> };
}

/** SyncKeyData: a branch's sync key panel. */
export interface BranchSyncKey {
    status: 'none' | 'active' | 'revoked';
    /** The branch's licence includes the online dashboard (`cloud_sync`). */
    cloudSync: boolean;
    maskedKey: string | null;
    source: 'till' | 'admin' | null;
    createdAt: string | null;
    deliveredAt: string | null;
    lastUsedAt: string | null;
    rotationPending: boolean;
    revokedAt: string | null;
    oldKeysInGrace: number;
}

export interface TenantMember {
    id: number;
    name: string;
    email: string;
    role: CompanyRole;
    roleLabel: string;
    isActive: boolean;
    isOwner: boolean;
    joinedAt: string | null;
    /** Uses an authenticator app to sign in (support can reset it). */
    twoFactorEnabled: boolean;
}

export interface TenantActivityRow {
    id: string;
    action: string;
    description: string;
    actorKind: 'admin' | 'user' | 'system' | 'other';
    actorName: string;
    createdAt: string | null;
}

export interface TenantStats {
    branches: number;
    branchesInactive: number;
    tills: number;
    users: number;
}

export interface TenantShowProps {
    tenant: Tenant;
    stats: TenantStats;
    branches: TenantBranch[];
    members: TenantMember[];
    activity: Paginated<TenantActivityRow>;
    nations: Option<Nation>[];
    roles: Option<CompanyRole>[];
    maxTills: number;
    /** Module 1.3: licences of this tenant and of each till. */
    licensing: TenantLicensing;
    plans: PlanOption[];
    /** Module 1.8: billing settings, balance, invoices and payments. Null without billing.manage (tab hidden). */
    billing: TenantBillingData | null;
    /** Module 1.11: the licence form. */
    branchLimits: BranchLimits;
    licenceOptions: LicenceOptions;
    /** Module 2.8: this business's moves to the cloud and reported local keys. */
    cloudLink: { moves: CloudMove[]; keys: LocalKeyRecord[] };
    /** P11: the setup fee of tills being added (per-till plans). */
    tillSetupFee: AddedTillFeeOptions;
    /** P11: held emails and the first emails' buttons. Null without billing.manage (tab hidden). */
    emails: TenantEmailsData | null;
    /** Salon W3b: read-only salon counts for a salon business while SALON_ONLINE is on, else null. */
    salon: TenantSalonSummary | null;
    /** W5: each shop's BikeBook card; absent while the connector is switched off (tab hidden). */
    workshop?: WorkshopTenantData;
    /** changePlan: licences.manage and billing.manage (audit SEC-4). */
    can: { manage: boolean; impersonate: boolean; manageLicences: boolean; changePlan: boolean };
}

/** SalonAdminSummary::for (salon W3b): counts only, no client data. */
export interface TenantSalonSummary {
    salonShops: number;
    stylists: number;
    feedsOn: number;
    requestsThisWeek: number;
    pendingRequests: number;
    /** Monday of this week (Europe/London), "2026-11-02". */
    weekStartsOn: string;
}

/** TenantEmails::for (P11): the business page's Emails tab. */
export interface TenantEmailsData {
    held: HeldEmailRow[];
    recent: HeldEmailRow[];
    welcomeHeld: boolean;
    passwordHeld: boolean;
    welcomeSentAt: string | null;
    /** The latest customer agreement (a signed one wins), null when none was sent (owner 2026-12-13). */
    agreement: { sentAt: string; email: string; reminders: number; signedAt: string | null; signedName: string | null; held: boolean } | null;
    /** Labels of the email kinds not sent automatically. */
    manualCategories: string[];
}
