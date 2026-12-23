<?php

namespace App\Enums;

/**
 * Deliberate audit events (ADR-025). Changes to audited models add dynamic `{model}.{created|updated|deleted|restored}`
 * events on top of these.
 */
enum AuditEvent: string
{
    case AuthLogin = 'auth.login';
    case AuthLoginFailed = 'auth.login_failed';
    case AuthLogout = 'auth.logout';
    case DiscountOverride = 'discount.override';
    case DiscountApproved = 'discount.approved';
    case DiscountApprovalIssued = 'discount.approval_issued';
    case DiscountApprovalFailed = 'discount.approval_failed';
    case OrderCancelled = 'order.cancelled';
    case OrderReturned = 'order.returned';
    case OfflineSaleReview = 'order.offline_review';
    case OrderReviewed = 'order.reviewed';
    case OnlineOrderCompleted = 'online_order.completed';
    case OnlineOrderCancelled = 'online_order.cancelled';
    case OnlineOrderPaid = 'online_order.paid';
    case OnlineOrderRefunded = 'online_order.refunded';
    case StockConflictResolved = 'stock_conflict.resolved';
    case StockAdjusted = 'stock_adjustment.created';
    case TransferSent = 'stock_transfer.sent';
    case TransferReceived = 'stock_transfer.received';
    case TransferCancelled = 'stock_transfer.cancelled';
    case PurchaseOrderPlaced = 'purchase_order.placed';
    case PurchaseOrderCancelled = 'purchase_order.cancelled';
    case PurchaseOrderClosed = 'purchase_order.closed';
    case GoodsReceived = 'purchase_order.received';
    case ExportRequested = 'export.requested';
    case ExportLinkIssued = 'export.link_issued';
    case SupplierReturned = 'supplier_return.created';
    case SupplierPaid = 'supplier_payment.recorded';
    case SupplierPaymentUpdated = 'supplier_payment.updated';
    case SupplierPaymentVoided = 'supplier_payment.voided';
    case CashShiftOpened = 'cash_shift.opened';
    case CashShiftClosed = 'cash_shift.closed';
    case CashMovementRecorded = 'cash_shift.movement';
    case UserAccessChanged = 'user.access_changed';
    case UserPasswordChanged = 'user.password_changed';
    case UserSessionsRevoked = 'user.sessions_revoked';

    public function label(): string
    {
        return match ($this) {
            self::AuthLogin => 'Sign-in',
            self::AuthLoginFailed => 'Failed sign-in',
            self::AuthLogout => 'Sign-out',
            self::DiscountOverride => 'Discount above the limit (own permission)',
            self::DiscountApproved => 'Discount approved by a manager',
            self::DiscountApprovalIssued => 'Discount approval granted',
            self::DiscountApprovalFailed => 'Discount approval refused',
            self::OrderCancelled => 'Order cancelled',
            self::OrderReturned => 'Items returned by a customer',
            self::OfflineSaleReview => 'Offline sale needs review',
            self::OrderReviewed => 'Flagged order reviewed',
            self::OnlineOrderCompleted => 'Online order sold',
            self::OnlineOrderCancelled => 'Online order cancelled',
            self::OnlineOrderPaid => 'Online order transfer received',
            self::OnlineOrderRefunded => 'Online order refunded',
            self::StockConflictResolved => 'Stock conflict resolved',
            self::StockAdjusted => 'Stock adjusted',
            self::TransferSent => 'Stock transfer sent',
            self::TransferReceived => 'Stock transfer received',
            self::TransferCancelled => 'Stock transfer cancelled',
            self::PurchaseOrderPlaced => 'Purchase order placed',
            self::PurchaseOrderCancelled => 'Purchase order cancelled',
            self::PurchaseOrderClosed => 'Purchase order closed',
            self::GoodsReceived => 'Goods received',
            self::ExportRequested => 'Export requested',
            self::ExportLinkIssued => 'Export download link issued',
            self::SupplierReturned => 'Goods returned to a supplier',
            self::SupplierPaid => 'Supplier payment recorded',
            self::SupplierPaymentUpdated => 'Supplier payment edited',
            self::SupplierPaymentVoided => 'Supplier payment voided',
            self::UserPasswordChanged => 'Password changed',
            self::UserSessionsRevoked => 'User signed out everywhere',
            self::CashShiftOpened => 'Cash drawer opened',
            self::CashShiftClosed => 'Cash drawer closed',
            self::CashMovementRecorded => 'Cash paid in or out',
            self::UserAccessChanged => 'User roles / stores changed',
        };
    }
}
