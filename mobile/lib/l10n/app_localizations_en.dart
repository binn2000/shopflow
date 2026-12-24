// ignore: unused_import
import 'package:intl/intl.dart' as intl;
import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for English (`en`).
class AppLocalizationsEn extends AppLocalizations {
  AppLocalizationsEn([String locale = 'en']) : super(locale);

  @override
  String get commonCancel => 'Cancel';

  @override
  String get commonSave => 'Save';

  @override
  String get commonRetry => 'Retry';

  @override
  String get commonClose => 'Close';

  @override
  String get commonDelete => 'Delete';

  @override
  String get commonEdit => 'Edit';

  @override
  String get commonAdd => 'Add';

  @override
  String get commonConfirm => 'Confirm';

  @override
  String get commonSearch => 'Search';

  @override
  String get commonName => 'Name';

  @override
  String get commonEmail => 'Email';

  @override
  String get commonPassword => 'Password';

  @override
  String get loginEnterEmail => 'Enter a valid email';

  @override
  String get loginEnterPassword => 'Enter your password';

  @override
  String get loginSignIn => 'Sign in';

  @override
  String get navHome => 'Home';

  @override
  String get navPos => 'Point of sale';

  @override
  String get navOrders => 'Orders';

  @override
  String get navCash => 'Cash drawer';

  @override
  String get navCustomers => 'Customers';

  @override
  String get navProducts => 'Products';

  @override
  String get navStock => 'Stock';

  @override
  String get navTransfers => 'Transfers';

  @override
  String get navPurchaseOrders => 'Purchase orders';

  @override
  String get navSuppliers => 'Suppliers';

  @override
  String get navReports => 'Reports';

  @override
  String get navExports => 'Exports';

  @override
  String get navStaff => 'Staff';

  @override
  String get navAuditLog => 'Audit log';

  @override
  String get navNotifications => 'Notifications';

  @override
  String get navMyAccount => 'My account';

  @override
  String shellSignOut(String name) {
    return 'Sign out ($name)';
  }

  @override
  String get pagedLoadMoreFailed => 'Could not load more. Retry';

  @override
  String profileRoles(String value) {
    return 'Roles: $value';
  }

  @override
  String profileStores(String value) {
    return 'Stores: $value';
  }

  @override
  String get profileEditNameOrEmail => 'Edit name or email';

  @override
  String get profileChangePassword => 'Change password';

  @override
  String get profileOtherDevicesSignedOut =>
      'Your other devices will be signed out';

  @override
  String get profileSignOut => 'Sign out';

  @override
  String get profileEditAccount => 'Edit account';

  @override
  String get profileEmailLogin => 'Email (login)';

  @override
  String get profileCurrentPassword => 'Current password';

  @override
  String get profileCurrentPasswordHelper =>
      'Needed to change your login email';

  @override
  String get profileNewPassword => 'New password';

  @override
  String get profileRepeatNewPassword => 'Repeat new password';

  @override
  String get profilePasswordTooShort =>
      'The new password needs at least 8 characters.';

  @override
  String get profilePasswordMismatch => 'The two new passwords do not match.';

  @override
  String get profilePasswordChanged => 'Password changed';

  @override
  String get languageTitle => 'Language';

  @override
  String get languageDevice => 'Device language';

  @override
  String get languageEnglish => 'English';

  @override
  String get languageVietnamese => 'Tiếng Việt';

  @override
  String get commonAmount => 'Amount';

  @override
  String get commonRemove => 'Remove';

  @override
  String get commonApply => 'Apply';

  @override
  String get commonBack => 'Back';

  @override
  String get methodCash => 'Cash';

  @override
  String get methodBankTransfer => 'Bank transfer';

  @override
  String get methodCard => 'Card';

  @override
  String posNoSellableProduct(String code) {
    return 'No sellable product for \"$code\"';
  }

  @override
  String get posScanHint => 'Scan or type SKU / barcode';

  @override
  String get posNotAssigned => 'You are not assigned to any store';

  @override
  String get posDrawerClosed => 'The cash drawer is closed';

  @override
  String get posOpenDrawer => 'Open it';

  @override
  String get posScanToStart => 'Scan a product to start a sale';

  @override
  String get posLess => 'Less';

  @override
  String get posMore => 'More';

  @override
  String posLineDiscountTitle(String name) {
    return 'Discount · $name';
  }

  @override
  String get posWalkIn => 'Walk-in customer';

  @override
  String get posItems => 'Items';

  @override
  String get posLineDiscounts => 'Line discounts';

  @override
  String get posSubtotal => 'Subtotal';

  @override
  String get posOrderDiscount => 'Order discount';

  @override
  String posOrderDiscountPercent(int value) {
    return 'Order discount ($value%)';
  }

  @override
  String get posTotal => 'Total';

  @override
  String posInclVat(String rate, String amount) {
    return 'incl. VAT $rate%: $amount';
  }

  @override
  String posDiscountApprovedBy(String name) {
    return 'Discount approved by $name';
  }

  @override
  String posDiscountNeedsApproval(int percent) {
    return 'Discount above $percent% needs manager approval';
  }

  @override
  String get posApprove => 'Approve';

  @override
  String get posClear => 'Clear';

  @override
  String get posCharge => 'Charge';

  @override
  String posChargeAmount(String amount) {
    return 'Charge $amount';
  }

  @override
  String get paymentNothingToPay => 'Nothing to pay.';

  @override
  String get paymentSplit => 'Split payment';

  @override
  String get paymentPaid => 'Paid';

  @override
  String get paymentRemaining => 'Remaining';

  @override
  String get paymentChange => 'Change';

  @override
  String get paymentUpdatePrices => 'Update prices';

  @override
  String get paymentConfirm => 'Confirm payment';

  @override
  String get paymentCashReceived => 'Cash received';

  @override
  String get paymentRemovePayment => 'Remove payment';

  @override
  String get paymentReference => 'Reference (optional)';

  @override
  String get paymentPricesUpdated =>
      'Prices updated. Check the total and confirm again.';

  @override
  String paymentStockLine(String sku, String available) {
    return '$sku: only $available left';
  }

  @override
  String paymentNotEnoughStock(String lines) {
    return 'Not enough stock. $lines.';
  }

  @override
  String paymentPricesChanged(String total) {
    return 'Prices changed: the total is now $total. Update the prices to continue.';
  }

  @override
  String paymentRetrySafe(String message) {
    return '$message Confirm again to retry — the sale will not be charged twice.';
  }

  @override
  String get paymentIssueNothingToPay => 'Nothing to pay: the total is 0.';

  @override
  String get paymentIssueAddPayment => 'Add a payment.';

  @override
  String get paymentIssueEnterAmount => 'Enter an amount for every payment.';

  @override
  String get paymentIssueSingleCash => 'Use a single cash payment.';

  @override
  String get paymentIssueNonCashTooHigh =>
      'Card and bank transfer payments cannot exceed the total.';

  @override
  String get paymentIssueNotCovered => 'Payments do not cover the total.';

  @override
  String get paymentIssueNoCashDue =>
      'No cash is due: remove the cash payment.';

  @override
  String receiptPaid(String code) {
    return 'Paid · $code';
  }

  @override
  String receiptChange(String amount) {
    return 'Change: $amount';
  }

  @override
  String get receiptPrint => 'Print';

  @override
  String get receiptPrintFailed => 'Could not print the receipt';

  @override
  String get receiptNewSale => 'New sale';

  @override
  String discountOn(String amount) {
    return 'On $amount';
  }

  @override
  String get discountPercent => 'Percent';

  @override
  String discountOverLimit(int percent) {
    return 'Above $percent% — needs manager approval before checkout.';
  }

  @override
  String get approvalTitle => 'Manager approval';

  @override
  String get approvalExplain =>
      'A manager approves the discounts of this sale as it is now. Changing the cart afterwards needs a new approval.';

  @override
  String get approvalManagerEmail => 'Manager email';

  @override
  String get customerTitle => 'Customer';

  @override
  String get customerSearchHint => 'Name or phone';

  @override
  String get customerNew => 'New customer';

  @override
  String get commonReason => 'Reason';

  @override
  String get commonStore => 'Store';

  @override
  String get commonAll => 'All';

  @override
  String get commonSomethingWentWrong => 'Something went wrong';

  @override
  String get commonDash => '—';

  @override
  String get statusCompleted => 'Completed';

  @override
  String get statusCancelled => 'Cancelled';

  @override
  String get ordersSearchHint => 'Order code, customer name or phone';

  @override
  String get ordersEmpty => 'No orders';

  @override
  String get ordersWalkIn => 'Walk-in';

  @override
  String ordersLines(int count) {
    return '$count lines';
  }

  @override
  String get orderTitle => 'Order';

  @override
  String get orderPrintReceipt => 'Print receipt';

  @override
  String orderCashier(String name) {
    return 'Cashier: $name';
  }

  @override
  String orderCancelledBy(String name, String reason) {
    return 'Cancelled by $name: $reason';
  }

  @override
  String orderReturnedQty(int count) {
    return 'returned $count';
  }

  @override
  String orderInclVat(String amount) {
    return 'incl. VAT $amount';
  }

  @override
  String orderPaymentChange(String amount) {
    return 'change $amount';
  }

  @override
  String get orderPaymentRefunded => 'refunded';

  @override
  String get orderReturns => 'Returns';

  @override
  String get orderWrittenOff => 'written off';

  @override
  String get orderNetOfReturns => 'Net of returns';

  @override
  String get orderReturnItems => 'Return items';

  @override
  String get orderCancelOrder => 'Cancel order';

  @override
  String orderGiveBack(String code, String amount, String method) {
    return '$code: give back $amount ($method)';
  }

  @override
  String get orderCancelled => 'Order cancelled';

  @override
  String get orderCancelQuestion => 'Cancel order?';

  @override
  String get orderCancelExplain =>
      'All items go back into stock and the payments are marked refunded. Return the money to the customer.';

  @override
  String get orderKeep => 'Keep';

  @override
  String get returnTitle => 'Return items';

  @override
  String returnAlreadyReturned(int count) {
    return 'already returned $count';
  }

  @override
  String get returnRefundPaidBy => 'Refund paid by';

  @override
  String get returnRestock => 'Put the goods back on the shelf';

  @override
  String get returnRestockHint => 'Turn off for damaged goods';

  @override
  String returnRetrySafe(String message) {
    return '$message Confirm again to retry — nothing is refunded twice.';
  }

  @override
  String get returnSubmit => 'Return';

  @override
  String get pdfReceipt => 'Receipt';

  @override
  String pdfTel(String phone) {
    return 'Tel $phone';
  }

  @override
  String get pdfDate => 'Date';

  @override
  String get pdfCashier => 'Cashier';

  @override
  String get pdfCustomer => 'Customer';

  @override
  String get pdfCancelled => 'CANCELLED';

  @override
  String get pdfLineDiscount => 'Line discount';

  @override
  String get pdfSubtotal => 'Subtotal';

  @override
  String get pdfDiscounts => 'Discounts';

  @override
  String get pdfTotal => 'TOTAL';

  @override
  String get pdfInclVat => 'incl. VAT';

  @override
  String pdfReturned(String code) {
    return 'Returned $code';
  }

  @override
  String get pdfThanks => 'Thank you!';

  @override
  String get commonNote => 'Note';

  @override
  String get commonQty => 'Qty';

  @override
  String get commonUnitCost => 'Unit cost';

  @override
  String get poTitle => 'Purchase order';

  @override
  String poExpected(String date) {
    return 'Expected $date';
  }

  @override
  String poNoteLine(String note) {
    return 'Note: $note';
  }

  @override
  String poReasonLine(String reason) {
    return 'Reason: $reason';
  }

  @override
  String poTotalLine(String amount) {
    return 'Total $amount';
  }

  @override
  String poLineReceived(int received, int ordered) {
    return 'Received $received/$ordered';
  }

  @override
  String poLineReturned(int count) {
    return 'Returned $count';
  }

  @override
  String get poGoodsReceipts => 'Goods receipts';

  @override
  String get poReturnedToSupplier => 'Returned to supplier';

  @override
  String get poReturnGoods => 'Return goods';

  @override
  String get poPlace => 'Place order';

  @override
  String get poPlaced => 'Purchase order placed';

  @override
  String get poReceiveGoods => 'Receive goods';

  @override
  String get poCancelled => 'Purchase order cancelled';

  @override
  String get poCloseOrder => 'Close order';

  @override
  String get poCloseQuestion => 'Close order? The rest will not be received.';

  @override
  String get poClosed => 'Purchase order closed';

  @override
  String receiveOnlyLeft(String sku, int count) {
    return '$sku: only $count left to receive';
  }

  @override
  String get receiveEnterOne => 'Enter at least one received quantity';

  @override
  String receiveExpected(String name, int count) {
    return '$name\\n$count expected';
  }

  @override
  String get receiveSubmit => 'Receive';

  @override
  String get returnGoodsTitle => 'Return goods to supplier';

  @override
  String returnGoodsOnlyCan(String sku, int count) {
    return '$sku: only $count can be returned';
  }

  @override
  String get returnGoodsEnterOne => 'Enter at least one quantity to return';

  @override
  String get returnGoodsSayWhy => 'Say why the goods go back';

  @override
  String returnGoodsCredited(String code, String amount) {
    return '$code: $amount credited';
  }

  @override
  String returnGoodsCanReturn(String name, int count) {
    return '$name\\n$count can be returned';
  }

  @override
  String get poStatusDraft => 'Draft';

  @override
  String get poStatusOrdered => 'Ordered';

  @override
  String get poStatusPartiallyReceived => 'Partially received';

  @override
  String get poStatusReceived => 'Received';

  @override
  String get poStatusCancelled => 'Cancelled';

  @override
  String get poStatusClosed => 'Closed';

  @override
  String get ledgerGoodsReceived => 'Goods received';

  @override
  String get ledgerGoodsReturned => 'Goods returned';

  @override
  String get ledgerPayment => 'Payment';

  @override
  String get commonSaveDraft => 'Save draft';

  @override
  String get poReceivingStore => 'Receiving store';

  @override
  String get poWaiting => 'Waiting';

  @override
  String get poNew => 'New order';

  @override
  String get poNoDeliveries => 'No deliveries expected';

  @override
  String get poNoOrders => 'No purchase orders';

  @override
  String get poNewTitle => 'New purchase order';

  @override
  String get poEditTitle => 'Edit purchase order';

  @override
  String poNotTracked(String name) {
    return '$name: stock is not tracked';
  }

  @override
  String poNoProduct(String code) {
    return 'No product for \"$code\"';
  }

  @override
  String get poChooseSupplier => 'Choose a supplier and add at least one line';

  @override
  String get poLineNeeds => 'Every line needs a quantity and a unit cost';

  @override
  String poSaveChanges(String amount) {
    return 'Save changes · $amount';
  }

  @override
  String poSaveDraftAmount(String amount) {
    return 'Save draft · $amount';
  }

  @override
  String get poCannotLoadSuppliers => 'Cannot load suppliers';

  @override
  String get poSupplier => 'Supplier';

  @override
  String get poExpectedOptional => 'Expected delivery (optional)';

  @override
  String get poSkuOrBarcode => 'SKU or barcode';

  @override
  String get poRemoveLine => 'Remove line';

  @override
  String get poOnlyDraft => 'Only draft purchase orders can be edited.';

  @override
  String get supplierSearchHint => 'Name, contact, phone or tax code';

  @override
  String get supplierPayablesTooltip => 'Supplier payables';

  @override
  String get supplierNewTooltip => 'New supplier';

  @override
  String get supplierEmpty => 'No suppliers found';

  @override
  String get supplierInactive => 'Inactive';

  @override
  String get supplierAccount => 'Account';

  @override
  String get supplierNewTitle => 'New supplier';

  @override
  String get supplierEditTitle => 'Edit supplier';

  @override
  String get supplierContact => 'Contact person';

  @override
  String get supplierPhone => 'Phone';

  @override
  String get supplierTaxCode => 'Tax code';

  @override
  String get supplierAddress => 'Address';

  @override
  String get supplierActive => 'Active';

  @override
  String supplierRequired(String field) {
    return '$field is required';
  }

  @override
  String get payablesEmpty => 'No goods have been received from suppliers yet';

  @override
  String get payablesTotalOwed => 'Total owed';

  @override
  String payablesSummary(String received, String paid) {
    return 'Received $received · paid $paid';
  }

  @override
  String payablesSummaryReturned(
    String received,
    String paid,
    String returned,
  ) {
    return 'Received $received · paid $paid · returned $returned';
  }

  @override
  String get accountPaid => 'Paid';

  @override
  String get accountOwed => 'Owed';

  @override
  String get accountRecordPayment => 'Record payment';

  @override
  String get accountLedger => 'Ledger';

  @override
  String get accountNothingYet => 'Nothing yet';

  @override
  String accountVoided(String reason) {
    return 'voided: $reason';
  }

  @override
  String get accountVoid => 'Void';

  @override
  String payTitle(String name) {
    return 'Pay $name';
  }

  @override
  String payEditTitle(String code) {
    return 'Edit payment $code';
  }

  @override
  String payEnterAmount(String amount) {
    return 'Enter an amount up to $amount';
  }

  @override
  String payOwed(String amount) {
    return 'Owed $amount';
  }

  @override
  String get payPaidBy => 'Paid by';

  @override
  String get payConfirm => 'Pay';

  @override
  String voidTitle(String code) {
    return 'Void $code?';
  }

  @override
  String get voidExplain =>
      'The payment stays in the ledger, struck out, and the amount counts as owed again.';

  @override
  String voidDone(String code) {
    return '$code voided';
  }

  @override
  String get commonApplyNow => 'Apply';

  @override
  String get stockSearchHint => 'Name, SKU or barcode';

  @override
  String get stockLowStock => 'Low stock';

  @override
  String get stockEmpty => 'No stock found';

  @override
  String get stockInactive => 'Inactive';

  @override
  String get ledgerTitle => 'Stock movements';

  @override
  String get ledgerAdjust => 'Adjust';

  @override
  String get ledgerAdjustTitle => 'Adjust stock';

  @override
  String get ledgerEmpty => 'No stock movements yet';

  @override
  String moveTypeOther(String type) {
    return '$type';
  }

  @override
  String get moveTypePurchase => 'Purchase';

  @override
  String get moveTypeSale => 'Sale';

  @override
  String get moveTypeSaleReturn => 'Sale return';

  @override
  String get moveTypeAdjustmentIn => 'Adjustment in';

  @override
  String get moveTypeAdjustmentOut => 'Adjustment out';

  @override
  String get moveTypeTransferIn => 'Transfer in';

  @override
  String get moveTypeTransferOut => 'Transfer out';

  @override
  String get moveTypePurchaseReturn => 'Purchase return';

  @override
  String adjustInStock(int count) {
    return 'In stock: $count';
  }

  @override
  String get adjustModeAdd => 'Add';

  @override
  String get adjustModeRemove => 'Remove';

  @override
  String get adjustModeCount => 'Count';

  @override
  String get adjustCountedQty => 'Counted quantity';

  @override
  String get adjustQuantity => 'Quantity';

  @override
  String adjustAfter(int count) {
    return 'After: $count';
  }

  @override
  String get adjustEnterQty => 'Enter a quantity';

  @override
  String get adjustGreaterThanZero => 'Must be greater than 0';

  @override
  String get adjustSameAsCurrent => 'Same as current stock';

  @override
  String adjustOnlyInStock(int count) {
    return 'Only $count in stock.';
  }

  @override
  String get reasonOpening => 'Opening stock';

  @override
  String get reasonCount => 'Stock count';

  @override
  String get reasonDamage => 'Damaged';

  @override
  String get reasonLoss => 'Lost / stolen';

  @override
  String get reasonFound => 'Found';

  @override
  String get reasonOther => 'Other';

  @override
  String get transferStatusInTransit => 'In transit';

  @override
  String get transferStatusReceived => 'Received';

  @override
  String get transferStatusCancelled => 'Cancelled';

  @override
  String get transfersSendStock => 'Send stock';

  @override
  String get transfersIncoming => 'Incoming';

  @override
  String get transfersOutgoing => 'Outgoing';

  @override
  String get transfersEmpty => 'No transfers';

  @override
  String transfersRoute(String from, String to, int count) {
    return '$from → $to · $count lines';
  }

  @override
  String get transferTitle => 'Transfer';

  @override
  String transferSentBy(String name) {
    return 'Sent by $name';
  }

  @override
  String transferReceivingNote(String note) {
    return 'Receiving note: $note';
  }

  @override
  String transferLineSent(int count) {
    return 'Sent $count';
  }

  @override
  String transferLineReceived(int received, int sent) {
    return 'Received $received/$sent';
  }

  @override
  String get transferReceive => 'Receive';

  @override
  String get transferCancel => 'Cancel transfer';

  @override
  String get transferCancelQuestion => 'Cancel transfer?';

  @override
  String get transferCancelExplain =>
      'All sent quantities go back into this store.';

  @override
  String get transferCancelled => 'Transfer cancelled';

  @override
  String get transferReceiveTitle => 'Receive stock';

  @override
  String transferCannotExceed(int count) {
    return 'Cannot exceed $count';
  }

  @override
  String get transferConfirmReceipt => 'Confirm receipt';

  @override
  String get sendTitle => 'Send stock';

  @override
  String get sendSubmit => 'Send';

  @override
  String get sendCannotLoadStores => 'Cannot load stores';

  @override
  String get sendTo => 'Send to';

  @override
  String get sendChooseDestination =>
      'Choose a destination and add at least one line';

  @override
  String sendOnlyInStock(String sku, int count) {
    return '$sku: only $count in stock';
  }

  @override
  String get cashMovePayIn => 'Pay in';

  @override
  String get cashMovePayOut => 'Pay out';

  @override
  String get cashClosedTitle => 'The drawer is closed';

  @override
  String get cashClosedHint =>
      'Open it with the cash you start with to track every sale in cash.';

  @override
  String get cashOpenDrawer => 'Open the drawer';

  @override
  String cashOpenedLine(String code, String time) {
    return '$code · opened $time';
  }

  @override
  String cashOpenedLineBy(String code, String time, String name) {
    return '$code · opened $time by $name';
  }

  @override
  String get cashExpectedInDrawer => 'Expected in the drawer';

  @override
  String get cashInOut => 'Cash in / out';

  @override
  String get cashCloseDrawer => 'Close the drawer';

  @override
  String get cashInAndOut => 'Cash in and out';

  @override
  String get cashOpeningFloat => 'Opening float';

  @override
  String cashSalesAll(int count) {
    return 'Cash sales ($count sales in all)';
  }

  @override
  String get cashGivenBackCancelled => 'Given back for cancelled sales';

  @override
  String get cashRefundedReturns => 'Refunded for returns';

  @override
  String get cashPaidIn => 'Paid in';

  @override
  String get cashPaidOut => 'Paid out';

  @override
  String cashNotInDrawer(String card, String transfer) {
    return 'Not in the drawer: card $card · transfers $transfer';
  }

  @override
  String get cashNoClosed => 'No closed shifts yet';

  @override
  String get cashClosedShifts => 'Closed shifts';

  @override
  String cashCounted(String amount) {
    return 'counted $amount';
  }

  @override
  String get cashBalanced => 'Balanced';

  @override
  String cashShort(String amount) {
    return 'Short $amount';
  }

  @override
  String cashOver(String amount) {
    return 'Over $amount';
  }

  @override
  String get cashShiftTitle => 'Shift';

  @override
  String cashOpenedAt(String time) {
    return 'Opened $time';
  }

  @override
  String cashOpenedAtBy(String time, String name) {
    return 'Opened $time by $name';
  }

  @override
  String cashClosedAt(String time) {
    return 'Closed $time';
  }

  @override
  String cashClosedAtBy(String time, String name) {
    return 'Closed $time by $name';
  }

  @override
  String get cashCashSales => 'Cash sales';

  @override
  String get cashGivenBackShort => 'Given back (cancelled)';

  @override
  String get cashRefundedShort => 'Refunded (returns)';

  @override
  String get cashExpected => 'Expected';

  @override
  String get cashCountedLabel => 'Counted';

  @override
  String get cashOpenDialogTitle => 'Open the cash drawer';

  @override
  String get cashFloatLabel => 'Cash in the drawer now (float)';

  @override
  String get cashNoteOptional => 'Note (optional)';

  @override
  String get cashOpenSubmit => 'Open';

  @override
  String get cashMovementTitle => 'Cash in or out';

  @override
  String cashMovementTooMuch(String amount) {
    return 'The drawer should hold $amount; you cannot take out more.';
  }

  @override
  String get cashMovementReasonHint =>
      'e.g. bank deposit, extra change from the safe';

  @override
  String get cashCloseDialogTitle => 'Close the cash drawer';

  @override
  String cashExpectedInDrawerValue(String amount) {
    return 'Expected in the drawer: $amount';
  }

  @override
  String get cashCountedCash => 'Cash counted';

  @override
  String cashShortBy(String amount) {
    return 'Short by $amount';
  }

  @override
  String cashOverBy(String amount) {
    return 'Over by $amount';
  }

  @override
  String get cashWhyDifferent => 'Why is it different?';

  @override
  String get cashCloseSubmit => 'Close drawer';

  @override
  String get reportsExportCsv => 'Export CSV';

  @override
  String get reportsMyExports => 'My exports';

  @override
  String get reportsExportQueued =>
      'Export queued. We will notify you when it is ready.';

  @override
  String get reportsView => 'View';

  @override
  String get reportsTabSales => 'Sales';

  @override
  String get reportsTabPurchases => 'Purchases';

  @override
  String get reportsTabStock => 'Stock';

  @override
  String get repRevenue => 'Revenue';

  @override
  String get repNetOfVat => 'Net of VAT';

  @override
  String get repGrossProfit => 'Gross profit';

  @override
  String get repOrders => 'Orders';

  @override
  String get repAverageOrder => 'Average order';

  @override
  String get repDiscounts => 'Discounts';

  @override
  String get repCancelled => 'Cancelled';

  @override
  String get repReturned => 'Returned';

  @override
  String get repRevenueAfterReturns => 'Revenue after returns';

  @override
  String get repProfitAfterReturns => 'Profit after returns';

  @override
  String repCostMissing(int count) {
    return '$count lines were sold before a cost price was set: profit is overstated for them.';
  }

  @override
  String get repByDay => 'By day';

  @override
  String get repBestSellers => 'Best sellers';

  @override
  String get repNoSales => 'No sales in this period';

  @override
  String repSold(String sku, int count) {
    return '$sku · $count sold';
  }

  @override
  String get repByCashier => 'By cashier';

  @override
  String get repPayments => 'Payments';

  @override
  String get repReceived => 'Received';

  @override
  String get repReceipts => 'Receipts';

  @override
  String get repOpenOrders => 'Open orders';

  @override
  String get repStillExpected => 'Still expected';

  @override
  String get repBySupplier => 'By supplier';

  @override
  String get repNothingReceived => 'Nothing received in this period';

  @override
  String repReceiptsCount(int count) {
    return '$count receipts';
  }

  @override
  String get repStockValueCost => 'Stock value (cost)';

  @override
  String get repUnits => 'Units';

  @override
  String get repProducts => 'Products';

  @override
  String get repOutOfStock => 'Out of stock';

  @override
  String get repLowStock => 'Low stock';

  @override
  String repStockCostMissing(int count) {
    return '$count products in stock have no cost price and count as 0 in the value.';
  }

  @override
  String get repNothingBelow => 'Nothing below its threshold';

  @override
  String dashToday(String date) {
    return 'Today · $date';
  }

  @override
  String dashSoldReturned(String sold, String returned) {
    return 'sold $sold · returned $returned';
  }

  @override
  String dashAvg(String amount) {
    return 'avg $amount';
  }

  @override
  String get dashStockValue => 'Stock value';

  @override
  String get dashLast7 => 'Last 7 days';

  @override
  String get dashBestToday => 'Best sellers today';

  @override
  String get dashNeedsAttention => 'Needs attention';

  @override
  String dashBarTooltip(String date, String amount, int count) {
    return '$date: $amount · $count orders';
  }

  @override
  String get dashNoSalesToday => 'No sales yet today';

  @override
  String dashLowOnStock(int count) {
    return '$count products low on stock';
  }

  @override
  String dashOutOfStock(int count) {
    return '$count products out of stock';
  }

  @override
  String dashDeliveriesWaiting(int count) {
    return '$count deliveries waiting';
  }

  @override
  String dashCancelledToday(int count) {
    return '$count orders cancelled today';
  }

  @override
  String get dashNothingAttention => 'Nothing needs attention';

  @override
  String get dashCannotLoad => 'Cannot load the dashboard';

  @override
  String get dashCannotLoadToday => 'Cannot load today’s sales';

  @override
  String dashOrdersAvg(int count, String amount) {
    return '$count orders · average $amount';
  }

  @override
  String dashSoldReturnedCap(String sold, String returned) {
    return 'Sold $sold · returned $returned';
  }

  @override
  String dashGrossProfit(String amount) {
    return 'Gross profit $amount';
  }

  @override
  String dashStockValueLine(String amount) {
    return 'Stock value $amount';
  }

  @override
  String dashLowStockCount(int count) {
    return '$count low stock';
  }

  @override
  String get commonDescription => 'Description';

  @override
  String get commonNone => 'None';

  @override
  String get commonDeleteTooltip => 'Delete';

  @override
  String get nameRequired => 'Name is required';

  @override
  String get skuRequired => 'SKU is required';

  @override
  String get priceRequired => 'Price is required';

  @override
  String get catTitleCategories => 'Categories';

  @override
  String get catTitleBrands => 'Brands';

  @override
  String get catTitleUnits => 'Units';

  @override
  String get catNewCategory => 'New category';

  @override
  String get catNewBrand => 'New brand';

  @override
  String get catNewUnit => 'New unit';

  @override
  String get catEditCategory => 'Edit category';

  @override
  String get catEditBrand => 'Edit brand';

  @override
  String get catEditUnit => 'Edit unit';

  @override
  String get catSearchCategories => 'Search categories';

  @override
  String get catSearchBrands => 'Search brands';

  @override
  String get catSearchUnits => 'Search units';

  @override
  String get catEmptyCategories => 'No categories yet';

  @override
  String get catEmptyBrands => 'No brands yet';

  @override
  String get catEmptyUnits => 'No units yet';

  @override
  String get catDeleteCategory => 'Delete category?';

  @override
  String get catDeleteBrand => 'Delete brand?';

  @override
  String get catDeleteUnit => 'Delete unit?';

  @override
  String catWillBeRemoved(String name) {
    return '\"$name\" will be removed.';
  }

  @override
  String get prodFixFields => 'Please fix the highlighted fields.';

  @override
  String get prodDeleteQ => 'Delete product?';

  @override
  String prodDeleteBody(String name) {
    return '\"$name\" will be removed from the catalog.';
  }

  @override
  String get prodEditTitle => 'Edit product';

  @override
  String get prodNewTitle => 'New product';

  @override
  String get prodSku => 'SKU (default variant)';

  @override
  String get prodBarcode => 'Barcode (EAN/UPC or internal, optional)';

  @override
  String get prodPrice => 'Price (VND, default variant)';

  @override
  String get prodCost => 'Cost price (VND, optional)';

  @override
  String get prodVat => 'VAT (included in price)';

  @override
  String get prodCategory => 'Category';

  @override
  String get prodBrand => 'Brand';

  @override
  String get prodUnit => 'Unit';

  @override
  String get prodTrack => 'Track inventory';

  @override
  String get prodNewTooltip => 'New product';

  @override
  String get prodSearchHint => 'Search by name or SKU';

  @override
  String get prodEmpty => 'No products found';

  @override
  String prodVariantsCount(int count) {
    return '$count variants';
  }

  @override
  String get prodVariants => 'Variants';

  @override
  String get prodAddVariant => 'Add variant';

  @override
  String get prodCannotLoadVariants => 'Could not load variants';

  @override
  String get prodDefault => 'Default';

  @override
  String get prodDeleteVariantTip => 'Delete variant';

  @override
  String get prodDeleteVariantQ => 'Delete variant?';

  @override
  String prodDeleteVariantBody(String name, String sku) {
    return '\"$name\" ($sku) will be removed.';
  }

  @override
  String get varNewTitle => 'New variant';

  @override
  String get varEditTitle => 'Edit variant';

  @override
  String get varName => 'Name (e.g. Bottle 1.5L)';

  @override
  String get varBarcode => 'Barcode (optional)';

  @override
  String get varPrice => 'Price (VND)';

  @override
  String get varDefault => 'Default variant';

  @override
  String get varDefaultHint => 'Mark another variant as default to change';

  @override
  String get custNewTooltip => 'New customer';

  @override
  String get custNewTitle => 'New customer';

  @override
  String get custEditTitle => 'Edit customer';

  @override
  String get custSearchHint => 'Name, phone or email';

  @override
  String get custEmpty => 'No customers found';

  @override
  String get custHistoryTip => 'Purchase history';

  @override
  String get custDeleteQ => 'Delete customer?';

  @override
  String get custNoPurchases => 'No purchases yet';

  @override
  String custReturnedAmt(String amount) {
    return 'returned $amount';
  }

  @override
  String get custSpent => 'Spent';

  @override
  String get custAverage => 'Average';

  @override
  String custLastPurchase(String time) {
    return 'Last purchase $time';
  }

  @override
  String custReturnedCap(String amount) {
    return 'Returned $amount';
  }

  @override
  String custCancelledCount(int count) {
    return '$count cancelled';
  }

  @override
  String get roleSuperAdmin => 'Super Admin';

  @override
  String get roleOwner => 'Owner';

  @override
  String get roleManager => 'Manager';

  @override
  String get roleCashier => 'Cashier';

  @override
  String get roleWarehouse => 'Warehouse';

  @override
  String staffEditTitle(String name) {
    return 'Edit $name';
  }

  @override
  String get staffNewTitle => 'New user';

  @override
  String get staffEmailLogin => 'Email (login)';

  @override
  String get staffNewPasswordOptional => 'New password (optional)';

  @override
  String get staffPassword => 'Password';

  @override
  String get staffPasswordKeep =>
      'Leave blank to keep the current one. A new password signs the user out everywhere.';

  @override
  String get staffPasswordMin => 'At least 8 characters';

  @override
  String get staffRoles => 'Roles';

  @override
  String get staffStores => 'Stores';

  @override
  String get staffOwnersAllStores => 'Owners reach every store automatically.';

  @override
  String get staffInactiveHint =>
      'Inactive users cannot sign in and are signed out everywhere.';

  @override
  String get staffNewTooltip => 'New user';

  @override
  String get staffSearchHint => 'Name or email';

  @override
  String get staffEmpty => 'No users found';

  @override
  String get staffAllStores => 'all stores';

  @override
  String get staffDeactivate => 'Deactivate';

  @override
  String get staffActivate => 'Activate';

  @override
  String staffWasDeactivated(String name) {
    return '$name was deactivated';
  }

  @override
  String staffActiveAgain(String name) {
    return '$name is active again';
  }

  @override
  String get staffDeleteQ => 'Delete user?';

  @override
  String staffDeleteBody(String name) {
    return '\"$name\" will be removed. A user with sales or documents cannot be deleted: deactivate the account instead.';
  }

  @override
  String get auditSearchHint => 'Search the description';

  @override
  String get auditEvent => 'Event';

  @override
  String get auditAllEvents => 'All events';

  @override
  String get auditEmpty => 'No activity recorded';

  @override
  String get auditSystem => 'System';

  @override
  String auditIp(String ip) {
    return 'IP $ip';
  }

  @override
  String get auditBefore => 'Before';

  @override
  String get auditAfter => 'After';

  @override
  String get auditContext => 'Context';

  @override
  String get exportsEmpty =>
      'No exports yet. Use the export button on Reports.';

  @override
  String exportsRows(int count) {
    return '$count rows';
  }

  @override
  String get exportsCannotOpen => 'Could not open the download';

  @override
  String get exportStatusPending => 'Waiting';

  @override
  String get exportStatusProcessing => 'Preparing';

  @override
  String get exportStatusReady => 'Ready';

  @override
  String get exportStatusFailed => 'Failed';

  @override
  String get exportKindOrders => 'Orders';

  @override
  String get exportKindPurchaseOrders => 'Purchase orders';

  @override
  String get exportKindStock => 'Stock';

  @override
  String get notifMarkAllRead => 'Mark all read';

  @override
  String get notifEmpty => 'No notifications';

  @override
  String offlineBannerWaiting(int count) {
    return '$count sale(s) saved on this device, waiting to sync';
  }

  @override
  String offlineBannerFailed(int count) {
    return '$count sale(s) refused by the server — tap to review';
  }

  @override
  String get offlineSyncNow => 'Sync now';

  @override
  String get offlineSyncing => 'Syncing…';

  @override
  String get offlineWebWarning =>
      'Do not clear this browser\'s data until the sales have synced.';

  @override
  String get offlineReceiptNote =>
      'Saved on this device. It will be sent to the server when the connection is back.';

  @override
  String get offlineRefusedApproval =>
      'A discount above the limit needs a manager\'s approval, which needs a connection. Lower the discount or get online.';

  @override
  String offlineRefusedTooMany(int max) {
    return '$max sales are waiting on this device. Get online to sync before selling more.';
  }

  @override
  String offlineRefusedTooOld(int hours) {
    return 'Sales have been waiting for more than $hours hours. Get online to sync before selling more.';
  }

  @override
  String get offlineRefusedNotSignedIn =>
      'Sign in and choose a store before selling.';

  @override
  String get offlinePageTitle => 'Offline sales';

  @override
  String get offlineWaitingTitle => 'Waiting to sync';

  @override
  String get offlineRefusedTitle => 'Refused by the server';

  @override
  String get offlineEmpty => 'Nothing waiting. Every sale is on the server.';

  @override
  String get offlineRetry => 'Try again';

  @override
  String get offlineDiscard => 'Discard';

  @override
  String get offlineDiscardTitle => 'Discard this sale?';

  @override
  String get offlineDiscardBody =>
      'The customer already paid. Only discard it after you have dealt with the sale some other way.';

  @override
  String offlineSoldAt(String time) {
    return 'Sold $time';
  }

  @override
  String offlineCatalogSize(int count) {
    return '$count products stored for offline selling';
  }

  @override
  String offlineOfflineScanMiss(String code) {
    return '\"$code\" is not in this device\'s offline catalog';
  }

  @override
  String get navReviews => 'To review';

  @override
  String get reviewsEmpty => 'Nothing waiting for review';

  @override
  String get customerOfflineList => 'Offline: customers saved on this device';

  @override
  String orderSoldOffline(String time) {
    return 'Sold offline, synced $time';
  }

  @override
  String orderReviewedBy(String user, String time) {
    return 'Reviewed by $user at $time';
  }

  @override
  String get orderMarkReviewed => 'Mark as reviewed';

  @override
  String get orderReviewNote => 'Note (optional)';

  @override
  String get orderReviewed => 'Order reviewed';

  @override
  String get flagNegativeStock => 'Stock went below zero';

  @override
  String get flagPriceChanged => 'Price changed after the sale';

  @override
  String get flagItemUnavailable => 'Item no longer on sale';

  @override
  String get flagCustomerUnavailable => 'Customer no longer active';

  @override
  String get flagClockAhead => 'Till clock ahead';

  @override
  String get flagClockSkewMinor => 'Till clock off';

  @override
  String get flagClockSkewMajor => 'Till clock far off';

  @override
  String get phoneInvalid => 'Enter a valid phone number';

  @override
  String get customerSavedWithSale =>
      'Saved with this sale and sent when the connection returns.';

  @override
  String get flagCustomerMatched =>
      'Phone belongs to a customer with another name';

  @override
  String get navOnlineOrders => 'Web orders';

  @override
  String get webOrderWaiting => 'Waiting';

  @override
  String get webOrderSold => 'Sold';

  @override
  String get webOrderCancelled => 'Cancelled';

  @override
  String get webOrdersEmpty => 'No web orders';

  @override
  String get webOrderCash => 'Cash on receipt';

  @override
  String get webOrderTransferWaiting => 'Transfer not seen yet';

  @override
  String get webOrderTransferReceived => 'Transfer received';

  @override
  String get webOrderDelivery => 'Delivery';

  @override
  String get webOrderPickup => 'Pick-up';

  @override
  String get webOrderFee => 'Delivery fee';

  @override
  String get pdfTotalWithDelivery => 'Total with delivery';

  @override
  String get repDeliveryFees => 'Delivery fees';

  @override
  String webOrderHeldUntil(String time) {
    return 'Goods held until $time';
  }

  @override
  String get webOrderConfirmTransfer => 'Confirm transfer';

  @override
  String get webOrderConfirmTransferHint =>
      'Check the bank account first. A paid order keeps its goods until you handle it.';

  @override
  String get webOrderSell => 'Hand over and record sale';

  @override
  String get webOrderSellHint =>
      'Use this when the customer has the goods and has paid: it records the sale and takes the stock.';

  @override
  String get webOrderCancel => 'Cancel web order';

  @override
  String get webOrderReason => 'Reason';

  @override
  String get webOrderRefundByHand =>
      'This order was paid: send the money back to the customer yourself.';

  @override
  String get navStockConflicts => 'Stock reconciliation';

  @override
  String get flagHeldStockTaken => 'Took goods held for web orders';

  @override
  String get webOrderOverdue => 'Paid, overdue';

  @override
  String get webOrderRefundDue => 'Refund due';

  @override
  String get webOrderRefunded => 'Refunded';

  @override
  String get webOrderLateTransfer => 'Money arrived after all';

  @override
  String get webOrderLateTransferHint =>
      'Record it only if the transfer is on the bank account. It then shows as a refund to make.';

  @override
  String get webOrderRecordRefund => 'Record refund';

  @override
  String get webOrderRefundByBank => 'Bank transfer';

  @override
  String get webOrderRefundByCash => 'Cash from drawer';

  @override
  String get webOrderRefundNote => 'Note (bank reference)';

  @override
  String get conflictsEmpty => 'Nothing to reconcile';

  @override
  String get conflictOversold => 'Offline sale: stock below zero';

  @override
  String get conflictTookHeld => 'Offline sale took held goods';

  @override
  String get conflictLatePayment => 'Late transfer: goods gone';

  @override
  String conflictShortNow(int count) {
    return 'short now: $count';
  }

  @override
  String get conflictResolve => 'Resolve';

  @override
  String get conflictResolveHint =>
      'First count or receive stock, or cancel a web order, until nothing is short.';

  @override
  String get conflictNote => 'What was done';
}
