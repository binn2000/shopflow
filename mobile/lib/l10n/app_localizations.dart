import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:intl/intl.dart' as intl;

import 'app_localizations_en.dart';
import 'app_localizations_vi.dart';

// ignore_for_file: type=lint

/// Callers can lookup localized strings with an instance of AppLocalizations
/// returned by `AppLocalizations.of(context)`.
///
/// Applications need to include `AppLocalizations.delegate()` in their app's
/// `localizationDelegates` list, and the locales they support in the app's
/// `supportedLocales` list. For example:
///
/// ```dart
/// import 'l10n/app_localizations.dart';
///
/// return MaterialApp(
///   localizationsDelegates: AppLocalizations.localizationsDelegates,
///   supportedLocales: AppLocalizations.supportedLocales,
///   home: MyApplicationHome(),
/// );
/// ```
///
/// ## Update pubspec.yaml
///
/// Please make sure to update your pubspec.yaml to include the following
/// packages:
///
/// ```yaml
/// dependencies:
///   # Internationalization support.
///   flutter_localizations:
///     sdk: flutter
///   intl: any # Use the pinned version from flutter_localizations
///
///   # Rest of dependencies
/// ```
///
/// ## iOS Applications
///
/// iOS applications define key application metadata, including supported
/// locales, in an Info.plist file that is built into the application bundle.
/// To configure the locales supported by your app, you’ll need to edit this
/// file.
///
/// First, open your project’s ios/Runner.xcworkspace Xcode workspace file.
/// Then, in the Project Navigator, open the Info.plist file under the Runner
/// project’s Runner folder.
///
/// Next, select the Information Property List item, select Add Item from the
/// Editor menu, then select Localizations from the pop-up menu.
///
/// Select and expand the newly-created Localizations item then, for each
/// locale your application supports, add a new item and select the locale
/// you wish to add from the pop-up menu in the Value field. This list should
/// be consistent with the languages listed in the AppLocalizations.supportedLocales
/// property.
abstract class AppLocalizations {
  AppLocalizations(String locale)
    : localeName = intl.Intl.canonicalizedLocale(locale.toString());

  final String localeName;

  static AppLocalizations of(BuildContext context) {
    return Localizations.of<AppLocalizations>(context, AppLocalizations)!;
  }

  static const LocalizationsDelegate<AppLocalizations> delegate =
      _AppLocalizationsDelegate();

  /// A list of this localizations delegate along with the default localizations
  /// delegates.
  ///
  /// Returns a list of localizations delegates containing this delegate along with
  /// GlobalMaterialLocalizations.delegate, GlobalCupertinoLocalizations.delegate,
  /// and GlobalWidgetsLocalizations.delegate.
  ///
  /// Additional delegates can be added by appending to this list in
  /// MaterialApp. This list does not have to be used at all if a custom list
  /// of delegates is preferred or required.
  static const List<LocalizationsDelegate<dynamic>> localizationsDelegates =
      <LocalizationsDelegate<dynamic>>[
        delegate,
        GlobalMaterialLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
      ];

  /// A list of this localizations delegate's supported locales.
  static const List<Locale> supportedLocales = <Locale>[
    Locale('en'),
    Locale('vi'),
  ];

  /// No description provided for @commonCancel.
  ///
  /// In en, this message translates to:
  /// **'Cancel'**
  String get commonCancel;

  /// No description provided for @commonSave.
  ///
  /// In en, this message translates to:
  /// **'Save'**
  String get commonSave;

  /// No description provided for @commonRetry.
  ///
  /// In en, this message translates to:
  /// **'Retry'**
  String get commonRetry;

  /// No description provided for @commonClose.
  ///
  /// In en, this message translates to:
  /// **'Close'**
  String get commonClose;

  /// No description provided for @commonDelete.
  ///
  /// In en, this message translates to:
  /// **'Delete'**
  String get commonDelete;

  /// No description provided for @commonEdit.
  ///
  /// In en, this message translates to:
  /// **'Edit'**
  String get commonEdit;

  /// No description provided for @commonAdd.
  ///
  /// In en, this message translates to:
  /// **'Add'**
  String get commonAdd;

  /// No description provided for @commonConfirm.
  ///
  /// In en, this message translates to:
  /// **'Confirm'**
  String get commonConfirm;

  /// No description provided for @commonSearch.
  ///
  /// In en, this message translates to:
  /// **'Search'**
  String get commonSearch;

  /// No description provided for @commonName.
  ///
  /// In en, this message translates to:
  /// **'Name'**
  String get commonName;

  /// No description provided for @commonEmail.
  ///
  /// In en, this message translates to:
  /// **'Email'**
  String get commonEmail;

  /// No description provided for @commonPassword.
  ///
  /// In en, this message translates to:
  /// **'Password'**
  String get commonPassword;

  /// No description provided for @loginEnterEmail.
  ///
  /// In en, this message translates to:
  /// **'Enter a valid email'**
  String get loginEnterEmail;

  /// No description provided for @loginEnterPassword.
  ///
  /// In en, this message translates to:
  /// **'Enter your password'**
  String get loginEnterPassword;

  /// No description provided for @loginSignIn.
  ///
  /// In en, this message translates to:
  /// **'Sign in'**
  String get loginSignIn;

  /// No description provided for @navHome.
  ///
  /// In en, this message translates to:
  /// **'Home'**
  String get navHome;

  /// No description provided for @navPos.
  ///
  /// In en, this message translates to:
  /// **'Point of sale'**
  String get navPos;

  /// No description provided for @navOrders.
  ///
  /// In en, this message translates to:
  /// **'Orders'**
  String get navOrders;

  /// No description provided for @navCash.
  ///
  /// In en, this message translates to:
  /// **'Cash drawer'**
  String get navCash;

  /// No description provided for @navCustomers.
  ///
  /// In en, this message translates to:
  /// **'Customers'**
  String get navCustomers;

  /// No description provided for @navProducts.
  ///
  /// In en, this message translates to:
  /// **'Products'**
  String get navProducts;

  /// No description provided for @navStock.
  ///
  /// In en, this message translates to:
  /// **'Stock'**
  String get navStock;

  /// No description provided for @navTransfers.
  ///
  /// In en, this message translates to:
  /// **'Transfers'**
  String get navTransfers;

  /// No description provided for @navPurchaseOrders.
  ///
  /// In en, this message translates to:
  /// **'Purchase orders'**
  String get navPurchaseOrders;

  /// No description provided for @navSuppliers.
  ///
  /// In en, this message translates to:
  /// **'Suppliers'**
  String get navSuppliers;

  /// No description provided for @navReports.
  ///
  /// In en, this message translates to:
  /// **'Reports'**
  String get navReports;

  /// No description provided for @navExports.
  ///
  /// In en, this message translates to:
  /// **'Exports'**
  String get navExports;

  /// No description provided for @navStaff.
  ///
  /// In en, this message translates to:
  /// **'Staff'**
  String get navStaff;

  /// No description provided for @navAuditLog.
  ///
  /// In en, this message translates to:
  /// **'Audit log'**
  String get navAuditLog;

  /// No description provided for @navNotifications.
  ///
  /// In en, this message translates to:
  /// **'Notifications'**
  String get navNotifications;

  /// No description provided for @navMyAccount.
  ///
  /// In en, this message translates to:
  /// **'My account'**
  String get navMyAccount;

  /// No description provided for @shellSignOut.
  ///
  /// In en, this message translates to:
  /// **'Sign out ({name})'**
  String shellSignOut(String name);

  /// No description provided for @pagedLoadMoreFailed.
  ///
  /// In en, this message translates to:
  /// **'Could not load more. Retry'**
  String get pagedLoadMoreFailed;

  /// No description provided for @profileRoles.
  ///
  /// In en, this message translates to:
  /// **'Roles: {value}'**
  String profileRoles(String value);

  /// No description provided for @profileStores.
  ///
  /// In en, this message translates to:
  /// **'Stores: {value}'**
  String profileStores(String value);

  /// No description provided for @profileEditNameOrEmail.
  ///
  /// In en, this message translates to:
  /// **'Edit name or email'**
  String get profileEditNameOrEmail;

  /// No description provided for @profileChangePassword.
  ///
  /// In en, this message translates to:
  /// **'Change password'**
  String get profileChangePassword;

  /// No description provided for @profileOtherDevicesSignedOut.
  ///
  /// In en, this message translates to:
  /// **'Your other devices will be signed out'**
  String get profileOtherDevicesSignedOut;

  /// No description provided for @profileSignOut.
  ///
  /// In en, this message translates to:
  /// **'Sign out'**
  String get profileSignOut;

  /// No description provided for @profileEditAccount.
  ///
  /// In en, this message translates to:
  /// **'Edit account'**
  String get profileEditAccount;

  /// No description provided for @profileEmailLogin.
  ///
  /// In en, this message translates to:
  /// **'Email (login)'**
  String get profileEmailLogin;

  /// No description provided for @profileCurrentPassword.
  ///
  /// In en, this message translates to:
  /// **'Current password'**
  String get profileCurrentPassword;

  /// No description provided for @profileCurrentPasswordHelper.
  ///
  /// In en, this message translates to:
  /// **'Needed to change your login email'**
  String get profileCurrentPasswordHelper;

  /// No description provided for @profileNewPassword.
  ///
  /// In en, this message translates to:
  /// **'New password'**
  String get profileNewPassword;

  /// No description provided for @profileRepeatNewPassword.
  ///
  /// In en, this message translates to:
  /// **'Repeat new password'**
  String get profileRepeatNewPassword;

  /// No description provided for @profilePasswordTooShort.
  ///
  /// In en, this message translates to:
  /// **'The new password needs at least 8 characters.'**
  String get profilePasswordTooShort;

  /// No description provided for @profilePasswordMismatch.
  ///
  /// In en, this message translates to:
  /// **'The two new passwords do not match.'**
  String get profilePasswordMismatch;

  /// No description provided for @profilePasswordChanged.
  ///
  /// In en, this message translates to:
  /// **'Password changed'**
  String get profilePasswordChanged;

  /// No description provided for @languageTitle.
  ///
  /// In en, this message translates to:
  /// **'Language'**
  String get languageTitle;

  /// No description provided for @languageDevice.
  ///
  /// In en, this message translates to:
  /// **'Device language'**
  String get languageDevice;

  /// No description provided for @languageEnglish.
  ///
  /// In en, this message translates to:
  /// **'English'**
  String get languageEnglish;

  /// No description provided for @languageVietnamese.
  ///
  /// In en, this message translates to:
  /// **'Tiếng Việt'**
  String get languageVietnamese;

  /// No description provided for @commonAmount.
  ///
  /// In en, this message translates to:
  /// **'Amount'**
  String get commonAmount;

  /// No description provided for @commonRemove.
  ///
  /// In en, this message translates to:
  /// **'Remove'**
  String get commonRemove;

  /// No description provided for @commonApply.
  ///
  /// In en, this message translates to:
  /// **'Apply'**
  String get commonApply;

  /// No description provided for @commonBack.
  ///
  /// In en, this message translates to:
  /// **'Back'**
  String get commonBack;

  /// No description provided for @methodCash.
  ///
  /// In en, this message translates to:
  /// **'Cash'**
  String get methodCash;

  /// No description provided for @methodBankTransfer.
  ///
  /// In en, this message translates to:
  /// **'Bank transfer'**
  String get methodBankTransfer;

  /// No description provided for @methodCard.
  ///
  /// In en, this message translates to:
  /// **'Card'**
  String get methodCard;

  /// No description provided for @posNoSellableProduct.
  ///
  /// In en, this message translates to:
  /// **'No sellable product for \"{code}\"'**
  String posNoSellableProduct(String code);

  /// No description provided for @posScanHint.
  ///
  /// In en, this message translates to:
  /// **'Scan or type SKU / barcode'**
  String get posScanHint;

  /// No description provided for @posNotAssigned.
  ///
  /// In en, this message translates to:
  /// **'You are not assigned to any store'**
  String get posNotAssigned;

  /// No description provided for @posDrawerClosed.
  ///
  /// In en, this message translates to:
  /// **'The cash drawer is closed'**
  String get posDrawerClosed;

  /// No description provided for @posOpenDrawer.
  ///
  /// In en, this message translates to:
  /// **'Open it'**
  String get posOpenDrawer;

  /// No description provided for @posScanToStart.
  ///
  /// In en, this message translates to:
  /// **'Scan a product to start a sale'**
  String get posScanToStart;

  /// No description provided for @posLess.
  ///
  /// In en, this message translates to:
  /// **'Less'**
  String get posLess;

  /// No description provided for @posMore.
  ///
  /// In en, this message translates to:
  /// **'More'**
  String get posMore;

  /// No description provided for @posLineDiscountTitle.
  ///
  /// In en, this message translates to:
  /// **'Discount · {name}'**
  String posLineDiscountTitle(String name);

  /// No description provided for @posWalkIn.
  ///
  /// In en, this message translates to:
  /// **'Walk-in customer'**
  String get posWalkIn;

  /// No description provided for @posItems.
  ///
  /// In en, this message translates to:
  /// **'Items'**
  String get posItems;

  /// No description provided for @posLineDiscounts.
  ///
  /// In en, this message translates to:
  /// **'Line discounts'**
  String get posLineDiscounts;

  /// No description provided for @posSubtotal.
  ///
  /// In en, this message translates to:
  /// **'Subtotal'**
  String get posSubtotal;

  /// No description provided for @posOrderDiscount.
  ///
  /// In en, this message translates to:
  /// **'Order discount'**
  String get posOrderDiscount;

  /// No description provided for @posOrderDiscountPercent.
  ///
  /// In en, this message translates to:
  /// **'Order discount ({value}%)'**
  String posOrderDiscountPercent(int value);

  /// No description provided for @posTotal.
  ///
  /// In en, this message translates to:
  /// **'Total'**
  String get posTotal;

  /// No description provided for @posInclVat.
  ///
  /// In en, this message translates to:
  /// **'incl. VAT {rate}%: {amount}'**
  String posInclVat(String rate, String amount);

  /// No description provided for @posDiscountApprovedBy.
  ///
  /// In en, this message translates to:
  /// **'Discount approved by {name}'**
  String posDiscountApprovedBy(String name);

  /// No description provided for @posDiscountNeedsApproval.
  ///
  /// In en, this message translates to:
  /// **'Discount above {percent}% needs manager approval'**
  String posDiscountNeedsApproval(int percent);

  /// No description provided for @posApprove.
  ///
  /// In en, this message translates to:
  /// **'Approve'**
  String get posApprove;

  /// No description provided for @posClear.
  ///
  /// In en, this message translates to:
  /// **'Clear'**
  String get posClear;

  /// No description provided for @posCharge.
  ///
  /// In en, this message translates to:
  /// **'Charge'**
  String get posCharge;

  /// No description provided for @posChargeAmount.
  ///
  /// In en, this message translates to:
  /// **'Charge {amount}'**
  String posChargeAmount(String amount);

  /// No description provided for @paymentNothingToPay.
  ///
  /// In en, this message translates to:
  /// **'Nothing to pay.'**
  String get paymentNothingToPay;

  /// No description provided for @paymentSplit.
  ///
  /// In en, this message translates to:
  /// **'Split payment'**
  String get paymentSplit;

  /// No description provided for @paymentPaid.
  ///
  /// In en, this message translates to:
  /// **'Paid'**
  String get paymentPaid;

  /// No description provided for @paymentRemaining.
  ///
  /// In en, this message translates to:
  /// **'Remaining'**
  String get paymentRemaining;

  /// No description provided for @paymentChange.
  ///
  /// In en, this message translates to:
  /// **'Change'**
  String get paymentChange;

  /// No description provided for @paymentUpdatePrices.
  ///
  /// In en, this message translates to:
  /// **'Update prices'**
  String get paymentUpdatePrices;

  /// No description provided for @paymentConfirm.
  ///
  /// In en, this message translates to:
  /// **'Confirm payment'**
  String get paymentConfirm;

  /// No description provided for @paymentCashReceived.
  ///
  /// In en, this message translates to:
  /// **'Cash received'**
  String get paymentCashReceived;

  /// No description provided for @paymentRemovePayment.
  ///
  /// In en, this message translates to:
  /// **'Remove payment'**
  String get paymentRemovePayment;

  /// No description provided for @paymentReference.
  ///
  /// In en, this message translates to:
  /// **'Reference (optional)'**
  String get paymentReference;

  /// No description provided for @paymentPricesUpdated.
  ///
  /// In en, this message translates to:
  /// **'Prices updated. Check the total and confirm again.'**
  String get paymentPricesUpdated;

  /// No description provided for @paymentStockLine.
  ///
  /// In en, this message translates to:
  /// **'{sku}: only {available} left'**
  String paymentStockLine(String sku, String available);

  /// No description provided for @paymentNotEnoughStock.
  ///
  /// In en, this message translates to:
  /// **'Not enough stock. {lines}.'**
  String paymentNotEnoughStock(String lines);

  /// No description provided for @paymentPricesChanged.
  ///
  /// In en, this message translates to:
  /// **'Prices changed: the total is now {total}. Update the prices to continue.'**
  String paymentPricesChanged(String total);

  /// No description provided for @paymentRetrySafe.
  ///
  /// In en, this message translates to:
  /// **'{message} Confirm again to retry — the sale will not be charged twice.'**
  String paymentRetrySafe(String message);

  /// No description provided for @paymentIssueNothingToPay.
  ///
  /// In en, this message translates to:
  /// **'Nothing to pay: the total is 0.'**
  String get paymentIssueNothingToPay;

  /// No description provided for @paymentIssueAddPayment.
  ///
  /// In en, this message translates to:
  /// **'Add a payment.'**
  String get paymentIssueAddPayment;

  /// No description provided for @paymentIssueEnterAmount.
  ///
  /// In en, this message translates to:
  /// **'Enter an amount for every payment.'**
  String get paymentIssueEnterAmount;

  /// No description provided for @paymentIssueSingleCash.
  ///
  /// In en, this message translates to:
  /// **'Use a single cash payment.'**
  String get paymentIssueSingleCash;

  /// No description provided for @paymentIssueNonCashTooHigh.
  ///
  /// In en, this message translates to:
  /// **'Card and bank transfer payments cannot exceed the total.'**
  String get paymentIssueNonCashTooHigh;

  /// No description provided for @paymentIssueNotCovered.
  ///
  /// In en, this message translates to:
  /// **'Payments do not cover the total.'**
  String get paymentIssueNotCovered;

  /// No description provided for @paymentIssueNoCashDue.
  ///
  /// In en, this message translates to:
  /// **'No cash is due: remove the cash payment.'**
  String get paymentIssueNoCashDue;

  /// No description provided for @receiptPaid.
  ///
  /// In en, this message translates to:
  /// **'Paid · {code}'**
  String receiptPaid(String code);

  /// No description provided for @receiptChange.
  ///
  /// In en, this message translates to:
  /// **'Change: {amount}'**
  String receiptChange(String amount);

  /// No description provided for @receiptPrint.
  ///
  /// In en, this message translates to:
  /// **'Print'**
  String get receiptPrint;

  /// No description provided for @receiptPrintFailed.
  ///
  /// In en, this message translates to:
  /// **'Could not print the receipt'**
  String get receiptPrintFailed;

  /// No description provided for @receiptNewSale.
  ///
  /// In en, this message translates to:
  /// **'New sale'**
  String get receiptNewSale;

  /// No description provided for @discountOn.
  ///
  /// In en, this message translates to:
  /// **'On {amount}'**
  String discountOn(String amount);

  /// No description provided for @discountPercent.
  ///
  /// In en, this message translates to:
  /// **'Percent'**
  String get discountPercent;

  /// No description provided for @discountOverLimit.
  ///
  /// In en, this message translates to:
  /// **'Above {percent}% — needs manager approval before checkout.'**
  String discountOverLimit(int percent);

  /// No description provided for @approvalTitle.
  ///
  /// In en, this message translates to:
  /// **'Manager approval'**
  String get approvalTitle;

  /// No description provided for @approvalExplain.
  ///
  /// In en, this message translates to:
  /// **'A manager approves the discounts of this sale as it is now. Changing the cart afterwards needs a new approval.'**
  String get approvalExplain;

  /// No description provided for @approvalManagerEmail.
  ///
  /// In en, this message translates to:
  /// **'Manager email'**
  String get approvalManagerEmail;

  /// No description provided for @customerTitle.
  ///
  /// In en, this message translates to:
  /// **'Customer'**
  String get customerTitle;

  /// No description provided for @customerSearchHint.
  ///
  /// In en, this message translates to:
  /// **'Name or phone'**
  String get customerSearchHint;

  /// No description provided for @customerNew.
  ///
  /// In en, this message translates to:
  /// **'New customer'**
  String get customerNew;

  /// No description provided for @commonReason.
  ///
  /// In en, this message translates to:
  /// **'Reason'**
  String get commonReason;

  /// No description provided for @commonStore.
  ///
  /// In en, this message translates to:
  /// **'Store'**
  String get commonStore;

  /// No description provided for @commonAll.
  ///
  /// In en, this message translates to:
  /// **'All'**
  String get commonAll;

  /// No description provided for @commonSomethingWentWrong.
  ///
  /// In en, this message translates to:
  /// **'Something went wrong'**
  String get commonSomethingWentWrong;

  /// No description provided for @commonDash.
  ///
  /// In en, this message translates to:
  /// **'—'**
  String get commonDash;

  /// No description provided for @statusCompleted.
  ///
  /// In en, this message translates to:
  /// **'Completed'**
  String get statusCompleted;

  /// No description provided for @statusCancelled.
  ///
  /// In en, this message translates to:
  /// **'Cancelled'**
  String get statusCancelled;

  /// No description provided for @ordersSearchHint.
  ///
  /// In en, this message translates to:
  /// **'Order code, customer name or phone'**
  String get ordersSearchHint;

  /// No description provided for @ordersEmpty.
  ///
  /// In en, this message translates to:
  /// **'No orders'**
  String get ordersEmpty;

  /// No description provided for @ordersWalkIn.
  ///
  /// In en, this message translates to:
  /// **'Walk-in'**
  String get ordersWalkIn;

  /// No description provided for @ordersLines.
  ///
  /// In en, this message translates to:
  /// **'{count} lines'**
  String ordersLines(int count);

  /// No description provided for @orderTitle.
  ///
  /// In en, this message translates to:
  /// **'Order'**
  String get orderTitle;

  /// No description provided for @orderPrintReceipt.
  ///
  /// In en, this message translates to:
  /// **'Print receipt'**
  String get orderPrintReceipt;

  /// No description provided for @orderCashier.
  ///
  /// In en, this message translates to:
  /// **'Cashier: {name}'**
  String orderCashier(String name);

  /// No description provided for @orderCancelledBy.
  ///
  /// In en, this message translates to:
  /// **'Cancelled by {name}: {reason}'**
  String orderCancelledBy(String name, String reason);

  /// No description provided for @orderReturnedQty.
  ///
  /// In en, this message translates to:
  /// **'returned {count}'**
  String orderReturnedQty(int count);

  /// No description provided for @orderInclVat.
  ///
  /// In en, this message translates to:
  /// **'incl. VAT {amount}'**
  String orderInclVat(String amount);

  /// No description provided for @orderPaymentChange.
  ///
  /// In en, this message translates to:
  /// **'change {amount}'**
  String orderPaymentChange(String amount);

  /// No description provided for @orderPaymentRefunded.
  ///
  /// In en, this message translates to:
  /// **'refunded'**
  String get orderPaymentRefunded;

  /// No description provided for @orderReturns.
  ///
  /// In en, this message translates to:
  /// **'Returns'**
  String get orderReturns;

  /// No description provided for @orderWrittenOff.
  ///
  /// In en, this message translates to:
  /// **'written off'**
  String get orderWrittenOff;

  /// No description provided for @orderNetOfReturns.
  ///
  /// In en, this message translates to:
  /// **'Net of returns'**
  String get orderNetOfReturns;

  /// No description provided for @orderReturnItems.
  ///
  /// In en, this message translates to:
  /// **'Return items'**
  String get orderReturnItems;

  /// No description provided for @orderCancelOrder.
  ///
  /// In en, this message translates to:
  /// **'Cancel order'**
  String get orderCancelOrder;

  /// No description provided for @orderGiveBack.
  ///
  /// In en, this message translates to:
  /// **'{code}: give back {amount} ({method})'**
  String orderGiveBack(String code, String amount, String method);

  /// No description provided for @orderCancelled.
  ///
  /// In en, this message translates to:
  /// **'Order cancelled'**
  String get orderCancelled;

  /// No description provided for @orderCancelQuestion.
  ///
  /// In en, this message translates to:
  /// **'Cancel order?'**
  String get orderCancelQuestion;

  /// No description provided for @orderCancelExplain.
  ///
  /// In en, this message translates to:
  /// **'All items go back into stock and the payments are marked refunded. Return the money to the customer.'**
  String get orderCancelExplain;

  /// No description provided for @orderKeep.
  ///
  /// In en, this message translates to:
  /// **'Keep'**
  String get orderKeep;

  /// No description provided for @returnTitle.
  ///
  /// In en, this message translates to:
  /// **'Return items'**
  String get returnTitle;

  /// No description provided for @returnAlreadyReturned.
  ///
  /// In en, this message translates to:
  /// **'already returned {count}'**
  String returnAlreadyReturned(int count);

  /// No description provided for @returnRefundPaidBy.
  ///
  /// In en, this message translates to:
  /// **'Refund paid by'**
  String get returnRefundPaidBy;

  /// No description provided for @returnRestock.
  ///
  /// In en, this message translates to:
  /// **'Put the goods back on the shelf'**
  String get returnRestock;

  /// No description provided for @returnRestockHint.
  ///
  /// In en, this message translates to:
  /// **'Turn off for damaged goods'**
  String get returnRestockHint;

  /// No description provided for @returnRetrySafe.
  ///
  /// In en, this message translates to:
  /// **'{message} Confirm again to retry — nothing is refunded twice.'**
  String returnRetrySafe(String message);

  /// No description provided for @returnSubmit.
  ///
  /// In en, this message translates to:
  /// **'Return'**
  String get returnSubmit;

  /// No description provided for @pdfReceipt.
  ///
  /// In en, this message translates to:
  /// **'Receipt'**
  String get pdfReceipt;

  /// No description provided for @pdfTel.
  ///
  /// In en, this message translates to:
  /// **'Tel {phone}'**
  String pdfTel(String phone);

  /// No description provided for @pdfDate.
  ///
  /// In en, this message translates to:
  /// **'Date'**
  String get pdfDate;

  /// No description provided for @pdfCashier.
  ///
  /// In en, this message translates to:
  /// **'Cashier'**
  String get pdfCashier;

  /// No description provided for @pdfCustomer.
  ///
  /// In en, this message translates to:
  /// **'Customer'**
  String get pdfCustomer;

  /// No description provided for @pdfCancelled.
  ///
  /// In en, this message translates to:
  /// **'CANCELLED'**
  String get pdfCancelled;

  /// No description provided for @pdfLineDiscount.
  ///
  /// In en, this message translates to:
  /// **'Line discount'**
  String get pdfLineDiscount;

  /// No description provided for @pdfSubtotal.
  ///
  /// In en, this message translates to:
  /// **'Subtotal'**
  String get pdfSubtotal;

  /// No description provided for @pdfDiscounts.
  ///
  /// In en, this message translates to:
  /// **'Discounts'**
  String get pdfDiscounts;

  /// No description provided for @pdfTotal.
  ///
  /// In en, this message translates to:
  /// **'TOTAL'**
  String get pdfTotal;

  /// No description provided for @pdfInclVat.
  ///
  /// In en, this message translates to:
  /// **'incl. VAT'**
  String get pdfInclVat;

  /// No description provided for @pdfReturned.
  ///
  /// In en, this message translates to:
  /// **'Returned {code}'**
  String pdfReturned(String code);

  /// No description provided for @pdfThanks.
  ///
  /// In en, this message translates to:
  /// **'Thank you!'**
  String get pdfThanks;

  /// No description provided for @commonNote.
  ///
  /// In en, this message translates to:
  /// **'Note'**
  String get commonNote;

  /// No description provided for @commonQty.
  ///
  /// In en, this message translates to:
  /// **'Qty'**
  String get commonQty;

  /// No description provided for @commonUnitCost.
  ///
  /// In en, this message translates to:
  /// **'Unit cost'**
  String get commonUnitCost;

  /// No description provided for @poTitle.
  ///
  /// In en, this message translates to:
  /// **'Purchase order'**
  String get poTitle;

  /// No description provided for @poExpected.
  ///
  /// In en, this message translates to:
  /// **'Expected {date}'**
  String poExpected(String date);

  /// No description provided for @poNoteLine.
  ///
  /// In en, this message translates to:
  /// **'Note: {note}'**
  String poNoteLine(String note);

  /// No description provided for @poReasonLine.
  ///
  /// In en, this message translates to:
  /// **'Reason: {reason}'**
  String poReasonLine(String reason);

  /// No description provided for @poTotalLine.
  ///
  /// In en, this message translates to:
  /// **'Total {amount}'**
  String poTotalLine(String amount);

  /// No description provided for @poLineReceived.
  ///
  /// In en, this message translates to:
  /// **'Received {received}/{ordered}'**
  String poLineReceived(int received, int ordered);

  /// No description provided for @poLineReturned.
  ///
  /// In en, this message translates to:
  /// **'Returned {count}'**
  String poLineReturned(int count);

  /// No description provided for @poGoodsReceipts.
  ///
  /// In en, this message translates to:
  /// **'Goods receipts'**
  String get poGoodsReceipts;

  /// No description provided for @poReturnedToSupplier.
  ///
  /// In en, this message translates to:
  /// **'Returned to supplier'**
  String get poReturnedToSupplier;

  /// No description provided for @poReturnGoods.
  ///
  /// In en, this message translates to:
  /// **'Return goods'**
  String get poReturnGoods;

  /// No description provided for @poPlace.
  ///
  /// In en, this message translates to:
  /// **'Place order'**
  String get poPlace;

  /// No description provided for @poPlaced.
  ///
  /// In en, this message translates to:
  /// **'Purchase order placed'**
  String get poPlaced;

  /// No description provided for @poReceiveGoods.
  ///
  /// In en, this message translates to:
  /// **'Receive goods'**
  String get poReceiveGoods;

  /// No description provided for @poCancelled.
  ///
  /// In en, this message translates to:
  /// **'Purchase order cancelled'**
  String get poCancelled;

  /// No description provided for @poCloseOrder.
  ///
  /// In en, this message translates to:
  /// **'Close order'**
  String get poCloseOrder;

  /// No description provided for @poCloseQuestion.
  ///
  /// In en, this message translates to:
  /// **'Close order? The rest will not be received.'**
  String get poCloseQuestion;

  /// No description provided for @poClosed.
  ///
  /// In en, this message translates to:
  /// **'Purchase order closed'**
  String get poClosed;

  /// No description provided for @receiveOnlyLeft.
  ///
  /// In en, this message translates to:
  /// **'{sku}: only {count} left to receive'**
  String receiveOnlyLeft(String sku, int count);

  /// No description provided for @receiveEnterOne.
  ///
  /// In en, this message translates to:
  /// **'Enter at least one received quantity'**
  String get receiveEnterOne;

  /// No description provided for @receiveExpected.
  ///
  /// In en, this message translates to:
  /// **'{name}\\n{count} expected'**
  String receiveExpected(String name, int count);

  /// No description provided for @receiveSubmit.
  ///
  /// In en, this message translates to:
  /// **'Receive'**
  String get receiveSubmit;

  /// No description provided for @returnGoodsTitle.
  ///
  /// In en, this message translates to:
  /// **'Return goods to supplier'**
  String get returnGoodsTitle;

  /// No description provided for @returnGoodsOnlyCan.
  ///
  /// In en, this message translates to:
  /// **'{sku}: only {count} can be returned'**
  String returnGoodsOnlyCan(String sku, int count);

  /// No description provided for @returnGoodsEnterOne.
  ///
  /// In en, this message translates to:
  /// **'Enter at least one quantity to return'**
  String get returnGoodsEnterOne;

  /// No description provided for @returnGoodsSayWhy.
  ///
  /// In en, this message translates to:
  /// **'Say why the goods go back'**
  String get returnGoodsSayWhy;

  /// No description provided for @returnGoodsCredited.
  ///
  /// In en, this message translates to:
  /// **'{code}: {amount} credited'**
  String returnGoodsCredited(String code, String amount);

  /// No description provided for @returnGoodsCanReturn.
  ///
  /// In en, this message translates to:
  /// **'{name}\\n{count} can be returned'**
  String returnGoodsCanReturn(String name, int count);

  /// No description provided for @poStatusDraft.
  ///
  /// In en, this message translates to:
  /// **'Draft'**
  String get poStatusDraft;

  /// No description provided for @poStatusOrdered.
  ///
  /// In en, this message translates to:
  /// **'Ordered'**
  String get poStatusOrdered;

  /// No description provided for @poStatusPartiallyReceived.
  ///
  /// In en, this message translates to:
  /// **'Partially received'**
  String get poStatusPartiallyReceived;

  /// No description provided for @poStatusReceived.
  ///
  /// In en, this message translates to:
  /// **'Received'**
  String get poStatusReceived;

  /// No description provided for @poStatusCancelled.
  ///
  /// In en, this message translates to:
  /// **'Cancelled'**
  String get poStatusCancelled;

  /// No description provided for @poStatusClosed.
  ///
  /// In en, this message translates to:
  /// **'Closed'**
  String get poStatusClosed;

  /// No description provided for @ledgerGoodsReceived.
  ///
  /// In en, this message translates to:
  /// **'Goods received'**
  String get ledgerGoodsReceived;

  /// No description provided for @ledgerGoodsReturned.
  ///
  /// In en, this message translates to:
  /// **'Goods returned'**
  String get ledgerGoodsReturned;

  /// No description provided for @ledgerPayment.
  ///
  /// In en, this message translates to:
  /// **'Payment'**
  String get ledgerPayment;

  /// No description provided for @commonSaveDraft.
  ///
  /// In en, this message translates to:
  /// **'Save draft'**
  String get commonSaveDraft;

  /// No description provided for @poReceivingStore.
  ///
  /// In en, this message translates to:
  /// **'Receiving store'**
  String get poReceivingStore;

  /// No description provided for @poWaiting.
  ///
  /// In en, this message translates to:
  /// **'Waiting'**
  String get poWaiting;

  /// No description provided for @poNew.
  ///
  /// In en, this message translates to:
  /// **'New order'**
  String get poNew;

  /// No description provided for @poNoDeliveries.
  ///
  /// In en, this message translates to:
  /// **'No deliveries expected'**
  String get poNoDeliveries;

  /// No description provided for @poNoOrders.
  ///
  /// In en, this message translates to:
  /// **'No purchase orders'**
  String get poNoOrders;

  /// No description provided for @poNewTitle.
  ///
  /// In en, this message translates to:
  /// **'New purchase order'**
  String get poNewTitle;

  /// No description provided for @poEditTitle.
  ///
  /// In en, this message translates to:
  /// **'Edit purchase order'**
  String get poEditTitle;

  /// No description provided for @poNotTracked.
  ///
  /// In en, this message translates to:
  /// **'{name}: stock is not tracked'**
  String poNotTracked(String name);

  /// No description provided for @poNoProduct.
  ///
  /// In en, this message translates to:
  /// **'No product for \"{code}\"'**
  String poNoProduct(String code);

  /// No description provided for @poChooseSupplier.
  ///
  /// In en, this message translates to:
  /// **'Choose a supplier and add at least one line'**
  String get poChooseSupplier;

  /// No description provided for @poLineNeeds.
  ///
  /// In en, this message translates to:
  /// **'Every line needs a quantity and a unit cost'**
  String get poLineNeeds;

  /// No description provided for @poSaveChanges.
  ///
  /// In en, this message translates to:
  /// **'Save changes · {amount}'**
  String poSaveChanges(String amount);

  /// No description provided for @poSaveDraftAmount.
  ///
  /// In en, this message translates to:
  /// **'Save draft · {amount}'**
  String poSaveDraftAmount(String amount);

  /// No description provided for @poCannotLoadSuppliers.
  ///
  /// In en, this message translates to:
  /// **'Cannot load suppliers'**
  String get poCannotLoadSuppliers;

  /// No description provided for @poSupplier.
  ///
  /// In en, this message translates to:
  /// **'Supplier'**
  String get poSupplier;

  /// No description provided for @poExpectedOptional.
  ///
  /// In en, this message translates to:
  /// **'Expected delivery (optional)'**
  String get poExpectedOptional;

  /// No description provided for @poSkuOrBarcode.
  ///
  /// In en, this message translates to:
  /// **'SKU or barcode'**
  String get poSkuOrBarcode;

  /// No description provided for @poRemoveLine.
  ///
  /// In en, this message translates to:
  /// **'Remove line'**
  String get poRemoveLine;

  /// No description provided for @poOnlyDraft.
  ///
  /// In en, this message translates to:
  /// **'Only draft purchase orders can be edited.'**
  String get poOnlyDraft;

  /// No description provided for @supplierSearchHint.
  ///
  /// In en, this message translates to:
  /// **'Name, contact, phone or tax code'**
  String get supplierSearchHint;

  /// No description provided for @supplierPayablesTooltip.
  ///
  /// In en, this message translates to:
  /// **'Supplier payables'**
  String get supplierPayablesTooltip;

  /// No description provided for @supplierNewTooltip.
  ///
  /// In en, this message translates to:
  /// **'New supplier'**
  String get supplierNewTooltip;

  /// No description provided for @supplierEmpty.
  ///
  /// In en, this message translates to:
  /// **'No suppliers found'**
  String get supplierEmpty;

  /// No description provided for @supplierInactive.
  ///
  /// In en, this message translates to:
  /// **'Inactive'**
  String get supplierInactive;

  /// No description provided for @supplierAccount.
  ///
  /// In en, this message translates to:
  /// **'Account'**
  String get supplierAccount;

  /// No description provided for @supplierNewTitle.
  ///
  /// In en, this message translates to:
  /// **'New supplier'**
  String get supplierNewTitle;

  /// No description provided for @supplierEditTitle.
  ///
  /// In en, this message translates to:
  /// **'Edit supplier'**
  String get supplierEditTitle;

  /// No description provided for @supplierContact.
  ///
  /// In en, this message translates to:
  /// **'Contact person'**
  String get supplierContact;

  /// No description provided for @supplierPhone.
  ///
  /// In en, this message translates to:
  /// **'Phone'**
  String get supplierPhone;

  /// No description provided for @supplierTaxCode.
  ///
  /// In en, this message translates to:
  /// **'Tax code'**
  String get supplierTaxCode;

  /// No description provided for @supplierAddress.
  ///
  /// In en, this message translates to:
  /// **'Address'**
  String get supplierAddress;

  /// No description provided for @supplierActive.
  ///
  /// In en, this message translates to:
  /// **'Active'**
  String get supplierActive;

  /// No description provided for @supplierRequired.
  ///
  /// In en, this message translates to:
  /// **'{field} is required'**
  String supplierRequired(String field);

  /// No description provided for @payablesEmpty.
  ///
  /// In en, this message translates to:
  /// **'No goods have been received from suppliers yet'**
  String get payablesEmpty;

  /// No description provided for @payablesTotalOwed.
  ///
  /// In en, this message translates to:
  /// **'Total owed'**
  String get payablesTotalOwed;

  /// No description provided for @payablesSummary.
  ///
  /// In en, this message translates to:
  /// **'Received {received} · paid {paid}'**
  String payablesSummary(String received, String paid);

  /// No description provided for @payablesSummaryReturned.
  ///
  /// In en, this message translates to:
  /// **'Received {received} · paid {paid} · returned {returned}'**
  String payablesSummaryReturned(String received, String paid, String returned);

  /// No description provided for @accountPaid.
  ///
  /// In en, this message translates to:
  /// **'Paid'**
  String get accountPaid;

  /// No description provided for @accountOwed.
  ///
  /// In en, this message translates to:
  /// **'Owed'**
  String get accountOwed;

  /// No description provided for @accountRecordPayment.
  ///
  /// In en, this message translates to:
  /// **'Record payment'**
  String get accountRecordPayment;

  /// No description provided for @accountLedger.
  ///
  /// In en, this message translates to:
  /// **'Ledger'**
  String get accountLedger;

  /// No description provided for @accountNothingYet.
  ///
  /// In en, this message translates to:
  /// **'Nothing yet'**
  String get accountNothingYet;

  /// No description provided for @accountVoided.
  ///
  /// In en, this message translates to:
  /// **'voided: {reason}'**
  String accountVoided(String reason);

  /// No description provided for @accountVoid.
  ///
  /// In en, this message translates to:
  /// **'Void'**
  String get accountVoid;

  /// No description provided for @payTitle.
  ///
  /// In en, this message translates to:
  /// **'Pay {name}'**
  String payTitle(String name);

  /// No description provided for @payEditTitle.
  ///
  /// In en, this message translates to:
  /// **'Edit payment {code}'**
  String payEditTitle(String code);

  /// No description provided for @payEnterAmount.
  ///
  /// In en, this message translates to:
  /// **'Enter an amount up to {amount}'**
  String payEnterAmount(String amount);

  /// No description provided for @payOwed.
  ///
  /// In en, this message translates to:
  /// **'Owed {amount}'**
  String payOwed(String amount);

  /// No description provided for @payPaidBy.
  ///
  /// In en, this message translates to:
  /// **'Paid by'**
  String get payPaidBy;

  /// No description provided for @payConfirm.
  ///
  /// In en, this message translates to:
  /// **'Pay'**
  String get payConfirm;

  /// No description provided for @voidTitle.
  ///
  /// In en, this message translates to:
  /// **'Void {code}?'**
  String voidTitle(String code);

  /// No description provided for @voidExplain.
  ///
  /// In en, this message translates to:
  /// **'The payment stays in the ledger, struck out, and the amount counts as owed again.'**
  String get voidExplain;

  /// No description provided for @voidDone.
  ///
  /// In en, this message translates to:
  /// **'{code} voided'**
  String voidDone(String code);

  /// No description provided for @commonApplyNow.
  ///
  /// In en, this message translates to:
  /// **'Apply'**
  String get commonApplyNow;

  /// No description provided for @stockSearchHint.
  ///
  /// In en, this message translates to:
  /// **'Name, SKU or barcode'**
  String get stockSearchHint;

  /// No description provided for @stockLowStock.
  ///
  /// In en, this message translates to:
  /// **'Low stock'**
  String get stockLowStock;

  /// No description provided for @stockEmpty.
  ///
  /// In en, this message translates to:
  /// **'No stock found'**
  String get stockEmpty;

  /// No description provided for @stockInactive.
  ///
  /// In en, this message translates to:
  /// **'Inactive'**
  String get stockInactive;

  /// No description provided for @ledgerTitle.
  ///
  /// In en, this message translates to:
  /// **'Stock movements'**
  String get ledgerTitle;

  /// No description provided for @ledgerAdjust.
  ///
  /// In en, this message translates to:
  /// **'Adjust'**
  String get ledgerAdjust;

  /// No description provided for @ledgerAdjustTitle.
  ///
  /// In en, this message translates to:
  /// **'Adjust stock'**
  String get ledgerAdjustTitle;

  /// No description provided for @ledgerEmpty.
  ///
  /// In en, this message translates to:
  /// **'No stock movements yet'**
  String get ledgerEmpty;

  /// No description provided for @moveTypeOther.
  ///
  /// In en, this message translates to:
  /// **'{type}'**
  String moveTypeOther(String type);

  /// No description provided for @moveTypePurchase.
  ///
  /// In en, this message translates to:
  /// **'Purchase'**
  String get moveTypePurchase;

  /// No description provided for @moveTypeSale.
  ///
  /// In en, this message translates to:
  /// **'Sale'**
  String get moveTypeSale;

  /// No description provided for @moveTypeSaleReturn.
  ///
  /// In en, this message translates to:
  /// **'Sale return'**
  String get moveTypeSaleReturn;

  /// No description provided for @moveTypeAdjustmentIn.
  ///
  /// In en, this message translates to:
  /// **'Adjustment in'**
  String get moveTypeAdjustmentIn;

  /// No description provided for @moveTypeAdjustmentOut.
  ///
  /// In en, this message translates to:
  /// **'Adjustment out'**
  String get moveTypeAdjustmentOut;

  /// No description provided for @moveTypeTransferIn.
  ///
  /// In en, this message translates to:
  /// **'Transfer in'**
  String get moveTypeTransferIn;

  /// No description provided for @moveTypeTransferOut.
  ///
  /// In en, this message translates to:
  /// **'Transfer out'**
  String get moveTypeTransferOut;

  /// No description provided for @moveTypePurchaseReturn.
  ///
  /// In en, this message translates to:
  /// **'Purchase return'**
  String get moveTypePurchaseReturn;

  /// No description provided for @adjustInStock.
  ///
  /// In en, this message translates to:
  /// **'In stock: {count}'**
  String adjustInStock(int count);

  /// No description provided for @adjustModeAdd.
  ///
  /// In en, this message translates to:
  /// **'Add'**
  String get adjustModeAdd;

  /// No description provided for @adjustModeRemove.
  ///
  /// In en, this message translates to:
  /// **'Remove'**
  String get adjustModeRemove;

  /// No description provided for @adjustModeCount.
  ///
  /// In en, this message translates to:
  /// **'Count'**
  String get adjustModeCount;

  /// No description provided for @adjustCountedQty.
  ///
  /// In en, this message translates to:
  /// **'Counted quantity'**
  String get adjustCountedQty;

  /// No description provided for @adjustQuantity.
  ///
  /// In en, this message translates to:
  /// **'Quantity'**
  String get adjustQuantity;

  /// No description provided for @adjustAfter.
  ///
  /// In en, this message translates to:
  /// **'After: {count}'**
  String adjustAfter(int count);

  /// No description provided for @adjustEnterQty.
  ///
  /// In en, this message translates to:
  /// **'Enter a quantity'**
  String get adjustEnterQty;

  /// No description provided for @adjustGreaterThanZero.
  ///
  /// In en, this message translates to:
  /// **'Must be greater than 0'**
  String get adjustGreaterThanZero;

  /// No description provided for @adjustSameAsCurrent.
  ///
  /// In en, this message translates to:
  /// **'Same as current stock'**
  String get adjustSameAsCurrent;

  /// No description provided for @adjustOnlyInStock.
  ///
  /// In en, this message translates to:
  /// **'Only {count} in stock.'**
  String adjustOnlyInStock(int count);

  /// No description provided for @reasonOpening.
  ///
  /// In en, this message translates to:
  /// **'Opening stock'**
  String get reasonOpening;

  /// No description provided for @reasonCount.
  ///
  /// In en, this message translates to:
  /// **'Stock count'**
  String get reasonCount;

  /// No description provided for @reasonDamage.
  ///
  /// In en, this message translates to:
  /// **'Damaged'**
  String get reasonDamage;

  /// No description provided for @reasonLoss.
  ///
  /// In en, this message translates to:
  /// **'Lost / stolen'**
  String get reasonLoss;

  /// No description provided for @reasonFound.
  ///
  /// In en, this message translates to:
  /// **'Found'**
  String get reasonFound;

  /// No description provided for @reasonOther.
  ///
  /// In en, this message translates to:
  /// **'Other'**
  String get reasonOther;

  /// No description provided for @transferStatusInTransit.
  ///
  /// In en, this message translates to:
  /// **'In transit'**
  String get transferStatusInTransit;

  /// No description provided for @transferStatusReceived.
  ///
  /// In en, this message translates to:
  /// **'Received'**
  String get transferStatusReceived;

  /// No description provided for @transferStatusCancelled.
  ///
  /// In en, this message translates to:
  /// **'Cancelled'**
  String get transferStatusCancelled;

  /// No description provided for @transfersSendStock.
  ///
  /// In en, this message translates to:
  /// **'Send stock'**
  String get transfersSendStock;

  /// No description provided for @transfersIncoming.
  ///
  /// In en, this message translates to:
  /// **'Incoming'**
  String get transfersIncoming;

  /// No description provided for @transfersOutgoing.
  ///
  /// In en, this message translates to:
  /// **'Outgoing'**
  String get transfersOutgoing;

  /// No description provided for @transfersEmpty.
  ///
  /// In en, this message translates to:
  /// **'No transfers'**
  String get transfersEmpty;

  /// No description provided for @transfersRoute.
  ///
  /// In en, this message translates to:
  /// **'{from} → {to} · {count} lines'**
  String transfersRoute(String from, String to, int count);

  /// No description provided for @transferTitle.
  ///
  /// In en, this message translates to:
  /// **'Transfer'**
  String get transferTitle;

  /// No description provided for @transferSentBy.
  ///
  /// In en, this message translates to:
  /// **'Sent by {name}'**
  String transferSentBy(String name);

  /// No description provided for @transferReceivingNote.
  ///
  /// In en, this message translates to:
  /// **'Receiving note: {note}'**
  String transferReceivingNote(String note);

  /// No description provided for @transferLineSent.
  ///
  /// In en, this message translates to:
  /// **'Sent {count}'**
  String transferLineSent(int count);

  /// No description provided for @transferLineReceived.
  ///
  /// In en, this message translates to:
  /// **'Received {received}/{sent}'**
  String transferLineReceived(int received, int sent);

  /// No description provided for @transferReceive.
  ///
  /// In en, this message translates to:
  /// **'Receive'**
  String get transferReceive;

  /// No description provided for @transferCancel.
  ///
  /// In en, this message translates to:
  /// **'Cancel transfer'**
  String get transferCancel;

  /// No description provided for @transferCancelQuestion.
  ///
  /// In en, this message translates to:
  /// **'Cancel transfer?'**
  String get transferCancelQuestion;

  /// No description provided for @transferCancelExplain.
  ///
  /// In en, this message translates to:
  /// **'All sent quantities go back into this store.'**
  String get transferCancelExplain;

  /// No description provided for @transferCancelled.
  ///
  /// In en, this message translates to:
  /// **'Transfer cancelled'**
  String get transferCancelled;

  /// No description provided for @transferReceiveTitle.
  ///
  /// In en, this message translates to:
  /// **'Receive stock'**
  String get transferReceiveTitle;

  /// No description provided for @transferCannotExceed.
  ///
  /// In en, this message translates to:
  /// **'Cannot exceed {count}'**
  String transferCannotExceed(int count);

  /// No description provided for @transferConfirmReceipt.
  ///
  /// In en, this message translates to:
  /// **'Confirm receipt'**
  String get transferConfirmReceipt;

  /// No description provided for @sendTitle.
  ///
  /// In en, this message translates to:
  /// **'Send stock'**
  String get sendTitle;

  /// No description provided for @sendSubmit.
  ///
  /// In en, this message translates to:
  /// **'Send'**
  String get sendSubmit;

  /// No description provided for @sendCannotLoadStores.
  ///
  /// In en, this message translates to:
  /// **'Cannot load stores'**
  String get sendCannotLoadStores;

  /// No description provided for @sendTo.
  ///
  /// In en, this message translates to:
  /// **'Send to'**
  String get sendTo;

  /// No description provided for @sendChooseDestination.
  ///
  /// In en, this message translates to:
  /// **'Choose a destination and add at least one line'**
  String get sendChooseDestination;

  /// No description provided for @sendOnlyInStock.
  ///
  /// In en, this message translates to:
  /// **'{sku}: only {count} in stock'**
  String sendOnlyInStock(String sku, int count);

  /// No description provided for @cashMovePayIn.
  ///
  /// In en, this message translates to:
  /// **'Pay in'**
  String get cashMovePayIn;

  /// No description provided for @cashMovePayOut.
  ///
  /// In en, this message translates to:
  /// **'Pay out'**
  String get cashMovePayOut;

  /// No description provided for @cashClosedTitle.
  ///
  /// In en, this message translates to:
  /// **'The drawer is closed'**
  String get cashClosedTitle;

  /// No description provided for @cashClosedHint.
  ///
  /// In en, this message translates to:
  /// **'Open it with the cash you start with to track every sale in cash.'**
  String get cashClosedHint;

  /// No description provided for @cashOpenDrawer.
  ///
  /// In en, this message translates to:
  /// **'Open the drawer'**
  String get cashOpenDrawer;

  /// No description provided for @cashOpenedLine.
  ///
  /// In en, this message translates to:
  /// **'{code} · opened {time}'**
  String cashOpenedLine(String code, String time);

  /// No description provided for @cashOpenedLineBy.
  ///
  /// In en, this message translates to:
  /// **'{code} · opened {time} by {name}'**
  String cashOpenedLineBy(String code, String time, String name);

  /// No description provided for @cashExpectedInDrawer.
  ///
  /// In en, this message translates to:
  /// **'Expected in the drawer'**
  String get cashExpectedInDrawer;

  /// No description provided for @cashInOut.
  ///
  /// In en, this message translates to:
  /// **'Cash in / out'**
  String get cashInOut;

  /// No description provided for @cashCloseDrawer.
  ///
  /// In en, this message translates to:
  /// **'Close the drawer'**
  String get cashCloseDrawer;

  /// No description provided for @cashInAndOut.
  ///
  /// In en, this message translates to:
  /// **'Cash in and out'**
  String get cashInAndOut;

  /// No description provided for @cashOpeningFloat.
  ///
  /// In en, this message translates to:
  /// **'Opening float'**
  String get cashOpeningFloat;

  /// No description provided for @cashSalesAll.
  ///
  /// In en, this message translates to:
  /// **'Cash sales ({count} sales in all)'**
  String cashSalesAll(int count);

  /// No description provided for @cashGivenBackCancelled.
  ///
  /// In en, this message translates to:
  /// **'Given back for cancelled sales'**
  String get cashGivenBackCancelled;

  /// No description provided for @cashRefundedReturns.
  ///
  /// In en, this message translates to:
  /// **'Refunded for returns'**
  String get cashRefundedReturns;

  /// No description provided for @cashPaidIn.
  ///
  /// In en, this message translates to:
  /// **'Paid in'**
  String get cashPaidIn;

  /// No description provided for @cashPaidOut.
  ///
  /// In en, this message translates to:
  /// **'Paid out'**
  String get cashPaidOut;

  /// No description provided for @cashNotInDrawer.
  ///
  /// In en, this message translates to:
  /// **'Not in the drawer: card {card} · transfers {transfer}'**
  String cashNotInDrawer(String card, String transfer);

  /// No description provided for @cashNoClosed.
  ///
  /// In en, this message translates to:
  /// **'No closed shifts yet'**
  String get cashNoClosed;

  /// No description provided for @cashClosedShifts.
  ///
  /// In en, this message translates to:
  /// **'Closed shifts'**
  String get cashClosedShifts;

  /// No description provided for @cashCounted.
  ///
  /// In en, this message translates to:
  /// **'counted {amount}'**
  String cashCounted(String amount);

  /// No description provided for @cashBalanced.
  ///
  /// In en, this message translates to:
  /// **'Balanced'**
  String get cashBalanced;

  /// No description provided for @cashShort.
  ///
  /// In en, this message translates to:
  /// **'Short {amount}'**
  String cashShort(String amount);

  /// No description provided for @cashOver.
  ///
  /// In en, this message translates to:
  /// **'Over {amount}'**
  String cashOver(String amount);

  /// No description provided for @cashShiftTitle.
  ///
  /// In en, this message translates to:
  /// **'Shift'**
  String get cashShiftTitle;

  /// No description provided for @cashOpenedAt.
  ///
  /// In en, this message translates to:
  /// **'Opened {time}'**
  String cashOpenedAt(String time);

  /// No description provided for @cashOpenedAtBy.
  ///
  /// In en, this message translates to:
  /// **'Opened {time} by {name}'**
  String cashOpenedAtBy(String time, String name);

  /// No description provided for @cashClosedAt.
  ///
  /// In en, this message translates to:
  /// **'Closed {time}'**
  String cashClosedAt(String time);

  /// No description provided for @cashClosedAtBy.
  ///
  /// In en, this message translates to:
  /// **'Closed {time} by {name}'**
  String cashClosedAtBy(String time, String name);

  /// No description provided for @cashCashSales.
  ///
  /// In en, this message translates to:
  /// **'Cash sales'**
  String get cashCashSales;

  /// No description provided for @cashGivenBackShort.
  ///
  /// In en, this message translates to:
  /// **'Given back (cancelled)'**
  String get cashGivenBackShort;

  /// No description provided for @cashRefundedShort.
  ///
  /// In en, this message translates to:
  /// **'Refunded (returns)'**
  String get cashRefundedShort;

  /// No description provided for @cashExpected.
  ///
  /// In en, this message translates to:
  /// **'Expected'**
  String get cashExpected;

  /// No description provided for @cashCountedLabel.
  ///
  /// In en, this message translates to:
  /// **'Counted'**
  String get cashCountedLabel;

  /// No description provided for @cashOpenDialogTitle.
  ///
  /// In en, this message translates to:
  /// **'Open the cash drawer'**
  String get cashOpenDialogTitle;

  /// No description provided for @cashFloatLabel.
  ///
  /// In en, this message translates to:
  /// **'Cash in the drawer now (float)'**
  String get cashFloatLabel;

  /// No description provided for @cashNoteOptional.
  ///
  /// In en, this message translates to:
  /// **'Note (optional)'**
  String get cashNoteOptional;

  /// No description provided for @cashOpenSubmit.
  ///
  /// In en, this message translates to:
  /// **'Open'**
  String get cashOpenSubmit;

  /// No description provided for @cashMovementTitle.
  ///
  /// In en, this message translates to:
  /// **'Cash in or out'**
  String get cashMovementTitle;

  /// No description provided for @cashMovementTooMuch.
  ///
  /// In en, this message translates to:
  /// **'The drawer should hold {amount}; you cannot take out more.'**
  String cashMovementTooMuch(String amount);

  /// No description provided for @cashMovementReasonHint.
  ///
  /// In en, this message translates to:
  /// **'e.g. bank deposit, extra change from the safe'**
  String get cashMovementReasonHint;

  /// No description provided for @cashCloseDialogTitle.
  ///
  /// In en, this message translates to:
  /// **'Close the cash drawer'**
  String get cashCloseDialogTitle;

  /// No description provided for @cashExpectedInDrawerValue.
  ///
  /// In en, this message translates to:
  /// **'Expected in the drawer: {amount}'**
  String cashExpectedInDrawerValue(String amount);

  /// No description provided for @cashCountedCash.
  ///
  /// In en, this message translates to:
  /// **'Cash counted'**
  String get cashCountedCash;

  /// No description provided for @cashShortBy.
  ///
  /// In en, this message translates to:
  /// **'Short by {amount}'**
  String cashShortBy(String amount);

  /// No description provided for @cashOverBy.
  ///
  /// In en, this message translates to:
  /// **'Over by {amount}'**
  String cashOverBy(String amount);

  /// No description provided for @cashWhyDifferent.
  ///
  /// In en, this message translates to:
  /// **'Why is it different?'**
  String get cashWhyDifferent;

  /// No description provided for @cashCloseSubmit.
  ///
  /// In en, this message translates to:
  /// **'Close drawer'**
  String get cashCloseSubmit;

  /// No description provided for @reportsExportCsv.
  ///
  /// In en, this message translates to:
  /// **'Export CSV'**
  String get reportsExportCsv;

  /// No description provided for @reportsMyExports.
  ///
  /// In en, this message translates to:
  /// **'My exports'**
  String get reportsMyExports;

  /// No description provided for @reportsExportQueued.
  ///
  /// In en, this message translates to:
  /// **'Export queued. We will notify you when it is ready.'**
  String get reportsExportQueued;

  /// No description provided for @reportsView.
  ///
  /// In en, this message translates to:
  /// **'View'**
  String get reportsView;

  /// No description provided for @reportsTabSales.
  ///
  /// In en, this message translates to:
  /// **'Sales'**
  String get reportsTabSales;

  /// No description provided for @reportsTabPurchases.
  ///
  /// In en, this message translates to:
  /// **'Purchases'**
  String get reportsTabPurchases;

  /// No description provided for @reportsTabStock.
  ///
  /// In en, this message translates to:
  /// **'Stock'**
  String get reportsTabStock;

  /// No description provided for @repRevenue.
  ///
  /// In en, this message translates to:
  /// **'Revenue'**
  String get repRevenue;

  /// No description provided for @repNetOfVat.
  ///
  /// In en, this message translates to:
  /// **'Net of VAT'**
  String get repNetOfVat;

  /// No description provided for @repGrossProfit.
  ///
  /// In en, this message translates to:
  /// **'Gross profit'**
  String get repGrossProfit;

  /// No description provided for @repOrders.
  ///
  /// In en, this message translates to:
  /// **'Orders'**
  String get repOrders;

  /// No description provided for @repAverageOrder.
  ///
  /// In en, this message translates to:
  /// **'Average order'**
  String get repAverageOrder;

  /// No description provided for @repDiscounts.
  ///
  /// In en, this message translates to:
  /// **'Discounts'**
  String get repDiscounts;

  /// No description provided for @repCancelled.
  ///
  /// In en, this message translates to:
  /// **'Cancelled'**
  String get repCancelled;

  /// No description provided for @repReturned.
  ///
  /// In en, this message translates to:
  /// **'Returned'**
  String get repReturned;

  /// No description provided for @repRevenueAfterReturns.
  ///
  /// In en, this message translates to:
  /// **'Revenue after returns'**
  String get repRevenueAfterReturns;

  /// No description provided for @repProfitAfterReturns.
  ///
  /// In en, this message translates to:
  /// **'Profit after returns'**
  String get repProfitAfterReturns;

  /// No description provided for @repCostMissing.
  ///
  /// In en, this message translates to:
  /// **'{count} lines were sold before a cost price was set: profit is overstated for them.'**
  String repCostMissing(int count);

  /// No description provided for @repByDay.
  ///
  /// In en, this message translates to:
  /// **'By day'**
  String get repByDay;

  /// No description provided for @repBestSellers.
  ///
  /// In en, this message translates to:
  /// **'Best sellers'**
  String get repBestSellers;

  /// No description provided for @repNoSales.
  ///
  /// In en, this message translates to:
  /// **'No sales in this period'**
  String get repNoSales;

  /// No description provided for @repSold.
  ///
  /// In en, this message translates to:
  /// **'{sku} · {count} sold'**
  String repSold(String sku, int count);

  /// No description provided for @repByCashier.
  ///
  /// In en, this message translates to:
  /// **'By cashier'**
  String get repByCashier;

  /// No description provided for @repPayments.
  ///
  /// In en, this message translates to:
  /// **'Payments'**
  String get repPayments;

  /// No description provided for @repReceived.
  ///
  /// In en, this message translates to:
  /// **'Received'**
  String get repReceived;

  /// No description provided for @repReceipts.
  ///
  /// In en, this message translates to:
  /// **'Receipts'**
  String get repReceipts;

  /// No description provided for @repOpenOrders.
  ///
  /// In en, this message translates to:
  /// **'Open orders'**
  String get repOpenOrders;

  /// No description provided for @repStillExpected.
  ///
  /// In en, this message translates to:
  /// **'Still expected'**
  String get repStillExpected;

  /// No description provided for @repBySupplier.
  ///
  /// In en, this message translates to:
  /// **'By supplier'**
  String get repBySupplier;

  /// No description provided for @repNothingReceived.
  ///
  /// In en, this message translates to:
  /// **'Nothing received in this period'**
  String get repNothingReceived;

  /// No description provided for @repReceiptsCount.
  ///
  /// In en, this message translates to:
  /// **'{count} receipts'**
  String repReceiptsCount(int count);

  /// No description provided for @repStockValueCost.
  ///
  /// In en, this message translates to:
  /// **'Stock value (cost)'**
  String get repStockValueCost;

  /// No description provided for @repUnits.
  ///
  /// In en, this message translates to:
  /// **'Units'**
  String get repUnits;

  /// No description provided for @repProducts.
  ///
  /// In en, this message translates to:
  /// **'Products'**
  String get repProducts;

  /// No description provided for @repOutOfStock.
  ///
  /// In en, this message translates to:
  /// **'Out of stock'**
  String get repOutOfStock;

  /// No description provided for @repLowStock.
  ///
  /// In en, this message translates to:
  /// **'Low stock'**
  String get repLowStock;

  /// No description provided for @repStockCostMissing.
  ///
  /// In en, this message translates to:
  /// **'{count} products in stock have no cost price and count as 0 in the value.'**
  String repStockCostMissing(int count);

  /// No description provided for @repNothingBelow.
  ///
  /// In en, this message translates to:
  /// **'Nothing below its threshold'**
  String get repNothingBelow;

  /// No description provided for @dashToday.
  ///
  /// In en, this message translates to:
  /// **'Today · {date}'**
  String dashToday(String date);

  /// No description provided for @dashSoldReturned.
  ///
  /// In en, this message translates to:
  /// **'sold {sold} · returned {returned}'**
  String dashSoldReturned(String sold, String returned);

  /// No description provided for @dashAvg.
  ///
  /// In en, this message translates to:
  /// **'avg {amount}'**
  String dashAvg(String amount);

  /// No description provided for @dashStockValue.
  ///
  /// In en, this message translates to:
  /// **'Stock value'**
  String get dashStockValue;

  /// No description provided for @dashLast7.
  ///
  /// In en, this message translates to:
  /// **'Last 7 days'**
  String get dashLast7;

  /// No description provided for @dashBestToday.
  ///
  /// In en, this message translates to:
  /// **'Best sellers today'**
  String get dashBestToday;

  /// No description provided for @dashNeedsAttention.
  ///
  /// In en, this message translates to:
  /// **'Needs attention'**
  String get dashNeedsAttention;

  /// No description provided for @dashBarTooltip.
  ///
  /// In en, this message translates to:
  /// **'{date}: {amount} · {count} orders'**
  String dashBarTooltip(String date, String amount, int count);

  /// No description provided for @dashNoSalesToday.
  ///
  /// In en, this message translates to:
  /// **'No sales yet today'**
  String get dashNoSalesToday;

  /// No description provided for @dashLowOnStock.
  ///
  /// In en, this message translates to:
  /// **'{count} products low on stock'**
  String dashLowOnStock(int count);

  /// No description provided for @dashOutOfStock.
  ///
  /// In en, this message translates to:
  /// **'{count} products out of stock'**
  String dashOutOfStock(int count);

  /// No description provided for @dashDeliveriesWaiting.
  ///
  /// In en, this message translates to:
  /// **'{count} deliveries waiting'**
  String dashDeliveriesWaiting(int count);

  /// No description provided for @dashCancelledToday.
  ///
  /// In en, this message translates to:
  /// **'{count} orders cancelled today'**
  String dashCancelledToday(int count);

  /// No description provided for @dashNothingAttention.
  ///
  /// In en, this message translates to:
  /// **'Nothing needs attention'**
  String get dashNothingAttention;

  /// No description provided for @dashCannotLoad.
  ///
  /// In en, this message translates to:
  /// **'Cannot load the dashboard'**
  String get dashCannotLoad;

  /// No description provided for @dashCannotLoadToday.
  ///
  /// In en, this message translates to:
  /// **'Cannot load today’s sales'**
  String get dashCannotLoadToday;

  /// No description provided for @dashOrdersAvg.
  ///
  /// In en, this message translates to:
  /// **'{count} orders · average {amount}'**
  String dashOrdersAvg(int count, String amount);

  /// No description provided for @dashSoldReturnedCap.
  ///
  /// In en, this message translates to:
  /// **'Sold {sold} · returned {returned}'**
  String dashSoldReturnedCap(String sold, String returned);

  /// No description provided for @dashGrossProfit.
  ///
  /// In en, this message translates to:
  /// **'Gross profit {amount}'**
  String dashGrossProfit(String amount);

  /// No description provided for @dashStockValueLine.
  ///
  /// In en, this message translates to:
  /// **'Stock value {amount}'**
  String dashStockValueLine(String amount);

  /// No description provided for @dashLowStockCount.
  ///
  /// In en, this message translates to:
  /// **'{count} low stock'**
  String dashLowStockCount(int count);

  /// No description provided for @commonDescription.
  ///
  /// In en, this message translates to:
  /// **'Description'**
  String get commonDescription;

  /// No description provided for @commonNone.
  ///
  /// In en, this message translates to:
  /// **'None'**
  String get commonNone;

  /// No description provided for @commonDeleteTooltip.
  ///
  /// In en, this message translates to:
  /// **'Delete'**
  String get commonDeleteTooltip;

  /// No description provided for @nameRequired.
  ///
  /// In en, this message translates to:
  /// **'Name is required'**
  String get nameRequired;

  /// No description provided for @skuRequired.
  ///
  /// In en, this message translates to:
  /// **'SKU is required'**
  String get skuRequired;

  /// No description provided for @priceRequired.
  ///
  /// In en, this message translates to:
  /// **'Price is required'**
  String get priceRequired;

  /// No description provided for @catTitleCategories.
  ///
  /// In en, this message translates to:
  /// **'Categories'**
  String get catTitleCategories;

  /// No description provided for @catTitleBrands.
  ///
  /// In en, this message translates to:
  /// **'Brands'**
  String get catTitleBrands;

  /// No description provided for @catTitleUnits.
  ///
  /// In en, this message translates to:
  /// **'Units'**
  String get catTitleUnits;

  /// No description provided for @catNewCategory.
  ///
  /// In en, this message translates to:
  /// **'New category'**
  String get catNewCategory;

  /// No description provided for @catNewBrand.
  ///
  /// In en, this message translates to:
  /// **'New brand'**
  String get catNewBrand;

  /// No description provided for @catNewUnit.
  ///
  /// In en, this message translates to:
  /// **'New unit'**
  String get catNewUnit;

  /// No description provided for @catEditCategory.
  ///
  /// In en, this message translates to:
  /// **'Edit category'**
  String get catEditCategory;

  /// No description provided for @catEditBrand.
  ///
  /// In en, this message translates to:
  /// **'Edit brand'**
  String get catEditBrand;

  /// No description provided for @catEditUnit.
  ///
  /// In en, this message translates to:
  /// **'Edit unit'**
  String get catEditUnit;

  /// No description provided for @catSearchCategories.
  ///
  /// In en, this message translates to:
  /// **'Search categories'**
  String get catSearchCategories;

  /// No description provided for @catSearchBrands.
  ///
  /// In en, this message translates to:
  /// **'Search brands'**
  String get catSearchBrands;

  /// No description provided for @catSearchUnits.
  ///
  /// In en, this message translates to:
  /// **'Search units'**
  String get catSearchUnits;

  /// No description provided for @catEmptyCategories.
  ///
  /// In en, this message translates to:
  /// **'No categories yet'**
  String get catEmptyCategories;

  /// No description provided for @catEmptyBrands.
  ///
  /// In en, this message translates to:
  /// **'No brands yet'**
  String get catEmptyBrands;

  /// No description provided for @catEmptyUnits.
  ///
  /// In en, this message translates to:
  /// **'No units yet'**
  String get catEmptyUnits;

  /// No description provided for @catDeleteCategory.
  ///
  /// In en, this message translates to:
  /// **'Delete category?'**
  String get catDeleteCategory;

  /// No description provided for @catDeleteBrand.
  ///
  /// In en, this message translates to:
  /// **'Delete brand?'**
  String get catDeleteBrand;

  /// No description provided for @catDeleteUnit.
  ///
  /// In en, this message translates to:
  /// **'Delete unit?'**
  String get catDeleteUnit;

  /// No description provided for @catWillBeRemoved.
  ///
  /// In en, this message translates to:
  /// **'\"{name}\" will be removed.'**
  String catWillBeRemoved(String name);

  /// No description provided for @prodFixFields.
  ///
  /// In en, this message translates to:
  /// **'Please fix the highlighted fields.'**
  String get prodFixFields;

  /// No description provided for @prodDeleteQ.
  ///
  /// In en, this message translates to:
  /// **'Delete product?'**
  String get prodDeleteQ;

  /// No description provided for @prodDeleteBody.
  ///
  /// In en, this message translates to:
  /// **'\"{name}\" will be removed from the catalog.'**
  String prodDeleteBody(String name);

  /// No description provided for @prodEditTitle.
  ///
  /// In en, this message translates to:
  /// **'Edit product'**
  String get prodEditTitle;

  /// No description provided for @prodNewTitle.
  ///
  /// In en, this message translates to:
  /// **'New product'**
  String get prodNewTitle;

  /// No description provided for @prodSku.
  ///
  /// In en, this message translates to:
  /// **'SKU (default variant)'**
  String get prodSku;

  /// No description provided for @prodBarcode.
  ///
  /// In en, this message translates to:
  /// **'Barcode (EAN/UPC or internal, optional)'**
  String get prodBarcode;

  /// No description provided for @prodPrice.
  ///
  /// In en, this message translates to:
  /// **'Price (VND, default variant)'**
  String get prodPrice;

  /// No description provided for @prodCost.
  ///
  /// In en, this message translates to:
  /// **'Cost price (VND, optional)'**
  String get prodCost;

  /// No description provided for @prodVat.
  ///
  /// In en, this message translates to:
  /// **'VAT (included in price)'**
  String get prodVat;

  /// No description provided for @prodCategory.
  ///
  /// In en, this message translates to:
  /// **'Category'**
  String get prodCategory;

  /// No description provided for @prodBrand.
  ///
  /// In en, this message translates to:
  /// **'Brand'**
  String get prodBrand;

  /// No description provided for @prodUnit.
  ///
  /// In en, this message translates to:
  /// **'Unit'**
  String get prodUnit;

  /// No description provided for @prodTrack.
  ///
  /// In en, this message translates to:
  /// **'Track inventory'**
  String get prodTrack;

  /// No description provided for @prodNewTooltip.
  ///
  /// In en, this message translates to:
  /// **'New product'**
  String get prodNewTooltip;

  /// No description provided for @prodSearchHint.
  ///
  /// In en, this message translates to:
  /// **'Search by name or SKU'**
  String get prodSearchHint;

  /// No description provided for @prodEmpty.
  ///
  /// In en, this message translates to:
  /// **'No products found'**
  String get prodEmpty;

  /// No description provided for @prodVariantsCount.
  ///
  /// In en, this message translates to:
  /// **'{count} variants'**
  String prodVariantsCount(int count);

  /// No description provided for @prodVariants.
  ///
  /// In en, this message translates to:
  /// **'Variants'**
  String get prodVariants;

  /// No description provided for @prodAddVariant.
  ///
  /// In en, this message translates to:
  /// **'Add variant'**
  String get prodAddVariant;

  /// No description provided for @prodCannotLoadVariants.
  ///
  /// In en, this message translates to:
  /// **'Could not load variants'**
  String get prodCannotLoadVariants;

  /// No description provided for @prodDefault.
  ///
  /// In en, this message translates to:
  /// **'Default'**
  String get prodDefault;

  /// No description provided for @prodDeleteVariantTip.
  ///
  /// In en, this message translates to:
  /// **'Delete variant'**
  String get prodDeleteVariantTip;

  /// No description provided for @prodDeleteVariantQ.
  ///
  /// In en, this message translates to:
  /// **'Delete variant?'**
  String get prodDeleteVariantQ;

  /// No description provided for @prodDeleteVariantBody.
  ///
  /// In en, this message translates to:
  /// **'\"{name}\" ({sku}) will be removed.'**
  String prodDeleteVariantBody(String name, String sku);

  /// No description provided for @varNewTitle.
  ///
  /// In en, this message translates to:
  /// **'New variant'**
  String get varNewTitle;

  /// No description provided for @varEditTitle.
  ///
  /// In en, this message translates to:
  /// **'Edit variant'**
  String get varEditTitle;

  /// No description provided for @varName.
  ///
  /// In en, this message translates to:
  /// **'Name (e.g. Bottle 1.5L)'**
  String get varName;

  /// No description provided for @varBarcode.
  ///
  /// In en, this message translates to:
  /// **'Barcode (optional)'**
  String get varBarcode;

  /// No description provided for @varPrice.
  ///
  /// In en, this message translates to:
  /// **'Price (VND)'**
  String get varPrice;

  /// No description provided for @varDefault.
  ///
  /// In en, this message translates to:
  /// **'Default variant'**
  String get varDefault;

  /// No description provided for @varDefaultHint.
  ///
  /// In en, this message translates to:
  /// **'Mark another variant as default to change'**
  String get varDefaultHint;

  /// No description provided for @custNewTooltip.
  ///
  /// In en, this message translates to:
  /// **'New customer'**
  String get custNewTooltip;

  /// No description provided for @custNewTitle.
  ///
  /// In en, this message translates to:
  /// **'New customer'**
  String get custNewTitle;

  /// No description provided for @custEditTitle.
  ///
  /// In en, this message translates to:
  /// **'Edit customer'**
  String get custEditTitle;

  /// No description provided for @custSearchHint.
  ///
  /// In en, this message translates to:
  /// **'Name, phone or email'**
  String get custSearchHint;

  /// No description provided for @custEmpty.
  ///
  /// In en, this message translates to:
  /// **'No customers found'**
  String get custEmpty;

  /// No description provided for @custHistoryTip.
  ///
  /// In en, this message translates to:
  /// **'Purchase history'**
  String get custHistoryTip;

  /// No description provided for @custDeleteQ.
  ///
  /// In en, this message translates to:
  /// **'Delete customer?'**
  String get custDeleteQ;

  /// No description provided for @custNoPurchases.
  ///
  /// In en, this message translates to:
  /// **'No purchases yet'**
  String get custNoPurchases;

  /// No description provided for @custReturnedAmt.
  ///
  /// In en, this message translates to:
  /// **'returned {amount}'**
  String custReturnedAmt(String amount);

  /// No description provided for @custSpent.
  ///
  /// In en, this message translates to:
  /// **'Spent'**
  String get custSpent;

  /// No description provided for @custAverage.
  ///
  /// In en, this message translates to:
  /// **'Average'**
  String get custAverage;

  /// No description provided for @custLastPurchase.
  ///
  /// In en, this message translates to:
  /// **'Last purchase {time}'**
  String custLastPurchase(String time);

  /// No description provided for @custReturnedCap.
  ///
  /// In en, this message translates to:
  /// **'Returned {amount}'**
  String custReturnedCap(String amount);

  /// No description provided for @custCancelledCount.
  ///
  /// In en, this message translates to:
  /// **'{count} cancelled'**
  String custCancelledCount(int count);

  /// No description provided for @roleSuperAdmin.
  ///
  /// In en, this message translates to:
  /// **'Super Admin'**
  String get roleSuperAdmin;

  /// No description provided for @roleOwner.
  ///
  /// In en, this message translates to:
  /// **'Owner'**
  String get roleOwner;

  /// No description provided for @roleManager.
  ///
  /// In en, this message translates to:
  /// **'Manager'**
  String get roleManager;

  /// No description provided for @roleCashier.
  ///
  /// In en, this message translates to:
  /// **'Cashier'**
  String get roleCashier;

  /// No description provided for @roleWarehouse.
  ///
  /// In en, this message translates to:
  /// **'Warehouse'**
  String get roleWarehouse;

  /// No description provided for @staffEditTitle.
  ///
  /// In en, this message translates to:
  /// **'Edit {name}'**
  String staffEditTitle(String name);

  /// No description provided for @staffNewTitle.
  ///
  /// In en, this message translates to:
  /// **'New user'**
  String get staffNewTitle;

  /// No description provided for @staffEmailLogin.
  ///
  /// In en, this message translates to:
  /// **'Email (login)'**
  String get staffEmailLogin;

  /// No description provided for @staffNewPasswordOptional.
  ///
  /// In en, this message translates to:
  /// **'New password (optional)'**
  String get staffNewPasswordOptional;

  /// No description provided for @staffPassword.
  ///
  /// In en, this message translates to:
  /// **'Password'**
  String get staffPassword;

  /// No description provided for @staffPasswordKeep.
  ///
  /// In en, this message translates to:
  /// **'Leave blank to keep the current one. A new password signs the user out everywhere.'**
  String get staffPasswordKeep;

  /// No description provided for @staffPasswordMin.
  ///
  /// In en, this message translates to:
  /// **'At least 8 characters'**
  String get staffPasswordMin;

  /// No description provided for @staffRoles.
  ///
  /// In en, this message translates to:
  /// **'Roles'**
  String get staffRoles;

  /// No description provided for @staffStores.
  ///
  /// In en, this message translates to:
  /// **'Stores'**
  String get staffStores;

  /// No description provided for @staffOwnersAllStores.
  ///
  /// In en, this message translates to:
  /// **'Owners reach every store automatically.'**
  String get staffOwnersAllStores;

  /// No description provided for @staffInactiveHint.
  ///
  /// In en, this message translates to:
  /// **'Inactive users cannot sign in and are signed out everywhere.'**
  String get staffInactiveHint;

  /// No description provided for @staffNewTooltip.
  ///
  /// In en, this message translates to:
  /// **'New user'**
  String get staffNewTooltip;

  /// No description provided for @staffSearchHint.
  ///
  /// In en, this message translates to:
  /// **'Name or email'**
  String get staffSearchHint;

  /// No description provided for @staffEmpty.
  ///
  /// In en, this message translates to:
  /// **'No users found'**
  String get staffEmpty;

  /// No description provided for @staffAllStores.
  ///
  /// In en, this message translates to:
  /// **'all stores'**
  String get staffAllStores;

  /// No description provided for @staffDeactivate.
  ///
  /// In en, this message translates to:
  /// **'Deactivate'**
  String get staffDeactivate;

  /// No description provided for @staffActivate.
  ///
  /// In en, this message translates to:
  /// **'Activate'**
  String get staffActivate;

  /// No description provided for @staffWasDeactivated.
  ///
  /// In en, this message translates to:
  /// **'{name} was deactivated'**
  String staffWasDeactivated(String name);

  /// No description provided for @staffActiveAgain.
  ///
  /// In en, this message translates to:
  /// **'{name} is active again'**
  String staffActiveAgain(String name);

  /// No description provided for @staffDeleteQ.
  ///
  /// In en, this message translates to:
  /// **'Delete user?'**
  String get staffDeleteQ;

  /// No description provided for @staffDeleteBody.
  ///
  /// In en, this message translates to:
  /// **'\"{name}\" will be removed. A user with sales or documents cannot be deleted: deactivate the account instead.'**
  String staffDeleteBody(String name);

  /// No description provided for @auditSearchHint.
  ///
  /// In en, this message translates to:
  /// **'Search the description'**
  String get auditSearchHint;

  /// No description provided for @auditEvent.
  ///
  /// In en, this message translates to:
  /// **'Event'**
  String get auditEvent;

  /// No description provided for @auditAllEvents.
  ///
  /// In en, this message translates to:
  /// **'All events'**
  String get auditAllEvents;

  /// No description provided for @auditEmpty.
  ///
  /// In en, this message translates to:
  /// **'No activity recorded'**
  String get auditEmpty;

  /// No description provided for @auditSystem.
  ///
  /// In en, this message translates to:
  /// **'System'**
  String get auditSystem;

  /// No description provided for @auditIp.
  ///
  /// In en, this message translates to:
  /// **'IP {ip}'**
  String auditIp(String ip);

  /// No description provided for @auditBefore.
  ///
  /// In en, this message translates to:
  /// **'Before'**
  String get auditBefore;

  /// No description provided for @auditAfter.
  ///
  /// In en, this message translates to:
  /// **'After'**
  String get auditAfter;

  /// No description provided for @auditContext.
  ///
  /// In en, this message translates to:
  /// **'Context'**
  String get auditContext;

  /// No description provided for @exportsEmpty.
  ///
  /// In en, this message translates to:
  /// **'No exports yet. Use the export button on Reports.'**
  String get exportsEmpty;

  /// No description provided for @exportsRows.
  ///
  /// In en, this message translates to:
  /// **'{count} rows'**
  String exportsRows(int count);

  /// No description provided for @exportsCannotOpen.
  ///
  /// In en, this message translates to:
  /// **'Could not open the download'**
  String get exportsCannotOpen;

  /// No description provided for @exportStatusPending.
  ///
  /// In en, this message translates to:
  /// **'Waiting'**
  String get exportStatusPending;

  /// No description provided for @exportStatusProcessing.
  ///
  /// In en, this message translates to:
  /// **'Preparing'**
  String get exportStatusProcessing;

  /// No description provided for @exportStatusReady.
  ///
  /// In en, this message translates to:
  /// **'Ready'**
  String get exportStatusReady;

  /// No description provided for @exportStatusFailed.
  ///
  /// In en, this message translates to:
  /// **'Failed'**
  String get exportStatusFailed;

  /// No description provided for @exportKindOrders.
  ///
  /// In en, this message translates to:
  /// **'Orders'**
  String get exportKindOrders;

  /// No description provided for @exportKindPurchaseOrders.
  ///
  /// In en, this message translates to:
  /// **'Purchase orders'**
  String get exportKindPurchaseOrders;

  /// No description provided for @exportKindStock.
  ///
  /// In en, this message translates to:
  /// **'Stock'**
  String get exportKindStock;

  /// No description provided for @notifMarkAllRead.
  ///
  /// In en, this message translates to:
  /// **'Mark all read'**
  String get notifMarkAllRead;

  /// No description provided for @notifEmpty.
  ///
  /// In en, this message translates to:
  /// **'No notifications'**
  String get notifEmpty;

  /// No description provided for @offlineBannerWaiting.
  ///
  /// In en, this message translates to:
  /// **'{count} sale(s) saved on this device, waiting to sync'**
  String offlineBannerWaiting(int count);

  /// No description provided for @offlineBannerFailed.
  ///
  /// In en, this message translates to:
  /// **'{count} sale(s) refused by the server — tap to review'**
  String offlineBannerFailed(int count);

  /// No description provided for @offlineSyncNow.
  ///
  /// In en, this message translates to:
  /// **'Sync now'**
  String get offlineSyncNow;

  /// No description provided for @offlineSyncing.
  ///
  /// In en, this message translates to:
  /// **'Syncing…'**
  String get offlineSyncing;

  /// No description provided for @offlineWebWarning.
  ///
  /// In en, this message translates to:
  /// **'Do not clear this browser\'s data until the sales have synced.'**
  String get offlineWebWarning;

  /// No description provided for @offlineReceiptNote.
  ///
  /// In en, this message translates to:
  /// **'Saved on this device. It will be sent to the server when the connection is back.'**
  String get offlineReceiptNote;

  /// No description provided for @offlineRefusedApproval.
  ///
  /// In en, this message translates to:
  /// **'A discount above the limit needs a manager\'s approval, which needs a connection. Lower the discount or get online.'**
  String get offlineRefusedApproval;

  /// No description provided for @offlineRefusedTooMany.
  ///
  /// In en, this message translates to:
  /// **'{max} sales are waiting on this device. Get online to sync before selling more.'**
  String offlineRefusedTooMany(int max);

  /// No description provided for @offlineRefusedTooOld.
  ///
  /// In en, this message translates to:
  /// **'Sales have been waiting for more than {hours} hours. Get online to sync before selling more.'**
  String offlineRefusedTooOld(int hours);

  /// No description provided for @offlineRefusedNotSignedIn.
  ///
  /// In en, this message translates to:
  /// **'Sign in and choose a store before selling.'**
  String get offlineRefusedNotSignedIn;

  /// No description provided for @offlinePageTitle.
  ///
  /// In en, this message translates to:
  /// **'Offline sales'**
  String get offlinePageTitle;

  /// No description provided for @offlineWaitingTitle.
  ///
  /// In en, this message translates to:
  /// **'Waiting to sync'**
  String get offlineWaitingTitle;

  /// No description provided for @offlineRefusedTitle.
  ///
  /// In en, this message translates to:
  /// **'Refused by the server'**
  String get offlineRefusedTitle;

  /// No description provided for @offlineEmpty.
  ///
  /// In en, this message translates to:
  /// **'Nothing waiting. Every sale is on the server.'**
  String get offlineEmpty;

  /// No description provided for @offlineRetry.
  ///
  /// In en, this message translates to:
  /// **'Try again'**
  String get offlineRetry;

  /// No description provided for @offlineDiscard.
  ///
  /// In en, this message translates to:
  /// **'Discard'**
  String get offlineDiscard;

  /// No description provided for @offlineDiscardTitle.
  ///
  /// In en, this message translates to:
  /// **'Discard this sale?'**
  String get offlineDiscardTitle;

  /// No description provided for @offlineDiscardBody.
  ///
  /// In en, this message translates to:
  /// **'The customer already paid. Only discard it after you have dealt with the sale some other way.'**
  String get offlineDiscardBody;

  /// No description provided for @offlineSoldAt.
  ///
  /// In en, this message translates to:
  /// **'Sold {time}'**
  String offlineSoldAt(String time);

  /// No description provided for @offlineCatalogSize.
  ///
  /// In en, this message translates to:
  /// **'{count} products stored for offline selling'**
  String offlineCatalogSize(int count);

  /// No description provided for @offlineOfflineScanMiss.
  ///
  /// In en, this message translates to:
  /// **'\"{code}\" is not in this device\'s offline catalog'**
  String offlineOfflineScanMiss(String code);

  /// No description provided for @navReviews.
  ///
  /// In en, this message translates to:
  /// **'To review'**
  String get navReviews;

  /// No description provided for @reviewsEmpty.
  ///
  /// In en, this message translates to:
  /// **'Nothing waiting for review'**
  String get reviewsEmpty;

  /// No description provided for @customerOfflineList.
  ///
  /// In en, this message translates to:
  /// **'Offline: customers saved on this device'**
  String get customerOfflineList;

  /// No description provided for @orderSoldOffline.
  ///
  /// In en, this message translates to:
  /// **'Sold offline, synced {time}'**
  String orderSoldOffline(String time);

  /// No description provided for @orderReviewedBy.
  ///
  /// In en, this message translates to:
  /// **'Reviewed by {user} at {time}'**
  String orderReviewedBy(String user, String time);

  /// No description provided for @orderMarkReviewed.
  ///
  /// In en, this message translates to:
  /// **'Mark as reviewed'**
  String get orderMarkReviewed;

  /// No description provided for @orderReviewNote.
  ///
  /// In en, this message translates to:
  /// **'Note (optional)'**
  String get orderReviewNote;

  /// No description provided for @orderReviewed.
  ///
  /// In en, this message translates to:
  /// **'Order reviewed'**
  String get orderReviewed;

  /// No description provided for @flagNegativeStock.
  ///
  /// In en, this message translates to:
  /// **'Stock went below zero'**
  String get flagNegativeStock;

  /// No description provided for @flagPriceChanged.
  ///
  /// In en, this message translates to:
  /// **'Price changed after the sale'**
  String get flagPriceChanged;

  /// No description provided for @flagItemUnavailable.
  ///
  /// In en, this message translates to:
  /// **'Item no longer on sale'**
  String get flagItemUnavailable;

  /// No description provided for @flagCustomerUnavailable.
  ///
  /// In en, this message translates to:
  /// **'Customer no longer active'**
  String get flagCustomerUnavailable;

  /// No description provided for @flagClockAhead.
  ///
  /// In en, this message translates to:
  /// **'Till clock ahead'**
  String get flagClockAhead;

  /// No description provided for @flagClockSkewMinor.
  ///
  /// In en, this message translates to:
  /// **'Till clock off'**
  String get flagClockSkewMinor;

  /// No description provided for @flagClockSkewMajor.
  ///
  /// In en, this message translates to:
  /// **'Till clock far off'**
  String get flagClockSkewMajor;

  /// No description provided for @phoneInvalid.
  ///
  /// In en, this message translates to:
  /// **'Enter a valid phone number'**
  String get phoneInvalid;

  /// No description provided for @customerSavedWithSale.
  ///
  /// In en, this message translates to:
  /// **'Saved with this sale and sent when the connection returns.'**
  String get customerSavedWithSale;

  /// No description provided for @flagCustomerMatched.
  ///
  /// In en, this message translates to:
  /// **'Phone belongs to a customer with another name'**
  String get flagCustomerMatched;

  /// No description provided for @navOnlineOrders.
  ///
  /// In en, this message translates to:
  /// **'Web orders'**
  String get navOnlineOrders;

  /// No description provided for @webOrderWaiting.
  ///
  /// In en, this message translates to:
  /// **'Waiting'**
  String get webOrderWaiting;

  /// No description provided for @webOrderSold.
  ///
  /// In en, this message translates to:
  /// **'Sold'**
  String get webOrderSold;

  /// No description provided for @webOrderCancelled.
  ///
  /// In en, this message translates to:
  /// **'Cancelled'**
  String get webOrderCancelled;

  /// No description provided for @webOrdersEmpty.
  ///
  /// In en, this message translates to:
  /// **'No web orders'**
  String get webOrdersEmpty;

  /// No description provided for @webOrderCash.
  ///
  /// In en, this message translates to:
  /// **'Cash on receipt'**
  String get webOrderCash;

  /// No description provided for @webOrderTransferWaiting.
  ///
  /// In en, this message translates to:
  /// **'Transfer not seen yet'**
  String get webOrderTransferWaiting;

  /// No description provided for @webOrderTransferReceived.
  ///
  /// In en, this message translates to:
  /// **'Transfer received'**
  String get webOrderTransferReceived;

  /// No description provided for @webOrderDelivery.
  ///
  /// In en, this message translates to:
  /// **'Delivery'**
  String get webOrderDelivery;

  /// No description provided for @webOrderPickup.
  ///
  /// In en, this message translates to:
  /// **'Pick-up'**
  String get webOrderPickup;

  /// No description provided for @webOrderFee.
  ///
  /// In en, this message translates to:
  /// **'Delivery fee'**
  String get webOrderFee;

  /// No description provided for @pdfTotalWithDelivery.
  ///
  /// In en, this message translates to:
  /// **'Total with delivery'**
  String get pdfTotalWithDelivery;

  /// No description provided for @repDeliveryFees.
  ///
  /// In en, this message translates to:
  /// **'Delivery fees'**
  String get repDeliveryFees;

  /// No description provided for @webOrderHeldUntil.
  ///
  /// In en, this message translates to:
  /// **'Goods held until {time}'**
  String webOrderHeldUntil(String time);

  /// No description provided for @webOrderConfirmTransfer.
  ///
  /// In en, this message translates to:
  /// **'Confirm transfer'**
  String get webOrderConfirmTransfer;

  /// No description provided for @webOrderConfirmTransferHint.
  ///
  /// In en, this message translates to:
  /// **'Check the bank account first. A paid order keeps its goods until you handle it.'**
  String get webOrderConfirmTransferHint;

  /// No description provided for @webOrderSell.
  ///
  /// In en, this message translates to:
  /// **'Hand over and record sale'**
  String get webOrderSell;

  /// No description provided for @webOrderSellHint.
  ///
  /// In en, this message translates to:
  /// **'Use this when the customer has the goods and has paid: it records the sale and takes the stock.'**
  String get webOrderSellHint;

  /// No description provided for @webOrderCancel.
  ///
  /// In en, this message translates to:
  /// **'Cancel web order'**
  String get webOrderCancel;

  /// No description provided for @webOrderReason.
  ///
  /// In en, this message translates to:
  /// **'Reason'**
  String get webOrderReason;

  /// No description provided for @webOrderRefundByHand.
  ///
  /// In en, this message translates to:
  /// **'This order was paid: send the money back to the customer yourself.'**
  String get webOrderRefundByHand;

  /// No description provided for @navStockConflicts.
  ///
  /// In en, this message translates to:
  /// **'Stock reconciliation'**
  String get navStockConflicts;

  /// No description provided for @flagHeldStockTaken.
  ///
  /// In en, this message translates to:
  /// **'Took goods held for web orders'**
  String get flagHeldStockTaken;

  /// No description provided for @webOrderOverdue.
  ///
  /// In en, this message translates to:
  /// **'Paid, overdue'**
  String get webOrderOverdue;

  /// No description provided for @webOrderRefundDue.
  ///
  /// In en, this message translates to:
  /// **'Refund due'**
  String get webOrderRefundDue;

  /// No description provided for @webOrderRefunded.
  ///
  /// In en, this message translates to:
  /// **'Refunded'**
  String get webOrderRefunded;

  /// No description provided for @webOrderLateTransfer.
  ///
  /// In en, this message translates to:
  /// **'Money arrived after all'**
  String get webOrderLateTransfer;

  /// No description provided for @webOrderLateTransferHint.
  ///
  /// In en, this message translates to:
  /// **'Record it only if the transfer is on the bank account. It then shows as a refund to make.'**
  String get webOrderLateTransferHint;

  /// No description provided for @webOrderRecordRefund.
  ///
  /// In en, this message translates to:
  /// **'Record refund'**
  String get webOrderRecordRefund;

  /// No description provided for @webOrderRefundByBank.
  ///
  /// In en, this message translates to:
  /// **'Bank transfer'**
  String get webOrderRefundByBank;

  /// No description provided for @webOrderRefundByCash.
  ///
  /// In en, this message translates to:
  /// **'Cash from drawer'**
  String get webOrderRefundByCash;

  /// No description provided for @webOrderRefundNote.
  ///
  /// In en, this message translates to:
  /// **'Note (bank reference)'**
  String get webOrderRefundNote;

  /// No description provided for @conflictsEmpty.
  ///
  /// In en, this message translates to:
  /// **'Nothing to reconcile'**
  String get conflictsEmpty;

  /// No description provided for @conflictOversold.
  ///
  /// In en, this message translates to:
  /// **'Offline sale: stock below zero'**
  String get conflictOversold;

  /// No description provided for @conflictTookHeld.
  ///
  /// In en, this message translates to:
  /// **'Offline sale took held goods'**
  String get conflictTookHeld;

  /// No description provided for @conflictLatePayment.
  ///
  /// In en, this message translates to:
  /// **'Late transfer: goods gone'**
  String get conflictLatePayment;

  /// No description provided for @conflictShortNow.
  ///
  /// In en, this message translates to:
  /// **'short now: {count}'**
  String conflictShortNow(int count);

  /// No description provided for @conflictResolve.
  ///
  /// In en, this message translates to:
  /// **'Resolve'**
  String get conflictResolve;

  /// No description provided for @conflictResolveHint.
  ///
  /// In en, this message translates to:
  /// **'First count or receive stock, or cancel a web order, until nothing is short.'**
  String get conflictResolveHint;

  /// No description provided for @conflictNote.
  ///
  /// In en, this message translates to:
  /// **'What was done'**
  String get conflictNote;
}

class _AppLocalizationsDelegate
    extends LocalizationsDelegate<AppLocalizations> {
  const _AppLocalizationsDelegate();

  @override
  Future<AppLocalizations> load(Locale locale) {
    return SynchronousFuture<AppLocalizations>(lookupAppLocalizations(locale));
  }

  @override
  bool isSupported(Locale locale) =>
      <String>['en', 'vi'].contains(locale.languageCode);

  @override
  bool shouldReload(_AppLocalizationsDelegate old) => false;
}

AppLocalizations lookupAppLocalizations(Locale locale) {
  // Lookup logic when only language code is specified.
  switch (locale.languageCode) {
    case 'en':
      return AppLocalizationsEn();
    case 'vi':
      return AppLocalizationsVi();
  }

  throw FlutterError(
    'AppLocalizations.delegate failed to load unsupported locale "$locale". This is likely '
    'an issue with the localizations generation tool. Please file an issue '
    'on GitHub with a reproducible sample app and the gen-l10n configuration '
    'that was used.',
  );
}
