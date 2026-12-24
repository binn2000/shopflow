// ignore: unused_import
import 'package:intl/intl.dart' as intl;
import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Vietnamese (`vi`).
class AppLocalizationsVi extends AppLocalizations {
  AppLocalizationsVi([String locale = 'vi']) : super(locale);

  @override
  String get commonCancel => 'Hủy';

  @override
  String get commonSave => 'Lưu';

  @override
  String get commonRetry => 'Thử lại';

  @override
  String get commonClose => 'Đóng';

  @override
  String get commonDelete => 'Xóa';

  @override
  String get commonEdit => 'Sửa';

  @override
  String get commonAdd => 'Thêm';

  @override
  String get commonConfirm => 'Xác nhận';

  @override
  String get commonSearch => 'Tìm kiếm';

  @override
  String get commonName => 'Tên';

  @override
  String get commonEmail => 'Email';

  @override
  String get commonPassword => 'Mật khẩu';

  @override
  String get loginEnterEmail => 'Nhập email hợp lệ';

  @override
  String get loginEnterPassword => 'Nhập mật khẩu';

  @override
  String get loginSignIn => 'Đăng nhập';

  @override
  String get navHome => 'Trang chủ';

  @override
  String get navPos => 'Bán hàng';

  @override
  String get navOrders => 'Đơn hàng';

  @override
  String get navCash => 'Két tiền';

  @override
  String get navCustomers => 'Khách hàng';

  @override
  String get navProducts => 'Sản phẩm';

  @override
  String get navStock => 'Tồn kho';

  @override
  String get navTransfers => 'Chuyển kho';

  @override
  String get navPurchaseOrders => 'Đơn nhập hàng';

  @override
  String get navSuppliers => 'Nhà cung cấp';

  @override
  String get navReports => 'Báo cáo';

  @override
  String get navExports => 'Xuất dữ liệu';

  @override
  String get navStaff => 'Nhân viên';

  @override
  String get navAuditLog => 'Nhật ký hoạt động';

  @override
  String get navNotifications => 'Thông báo';

  @override
  String get navMyAccount => 'Tài khoản của tôi';

  @override
  String shellSignOut(String name) {
    return 'Đăng xuất ($name)';
  }

  @override
  String get pagedLoadMoreFailed => 'Không tải thêm được. Thử lại';

  @override
  String profileRoles(String value) {
    return 'Vai trò: $value';
  }

  @override
  String profileStores(String value) {
    return 'Cửa hàng: $value';
  }

  @override
  String get profileEditNameOrEmail => 'Sửa tên hoặc email';

  @override
  String get profileChangePassword => 'Đổi mật khẩu';

  @override
  String get profileOtherDevicesSignedOut =>
      'Các thiết bị khác sẽ bị đăng xuất';

  @override
  String get profileSignOut => 'Đăng xuất';

  @override
  String get profileEditAccount => 'Sửa tài khoản';

  @override
  String get profileEmailLogin => 'Email (đăng nhập)';

  @override
  String get profileCurrentPassword => 'Mật khẩu hiện tại';

  @override
  String get profileCurrentPasswordHelper => 'Cần khi đổi email đăng nhập';

  @override
  String get profileNewPassword => 'Mật khẩu mới';

  @override
  String get profileRepeatNewPassword => 'Nhập lại mật khẩu mới';

  @override
  String get profilePasswordTooShort => 'Mật khẩu mới cần ít nhất 8 ký tự.';

  @override
  String get profilePasswordMismatch => 'Hai mật khẩu mới không khớp.';

  @override
  String get profilePasswordChanged => 'Đã đổi mật khẩu';

  @override
  String get languageTitle => 'Ngôn ngữ';

  @override
  String get languageDevice => 'Theo thiết bị';

  @override
  String get languageEnglish => 'English';

  @override
  String get languageVietnamese => 'Tiếng Việt';

  @override
  String get commonAmount => 'Số tiền';

  @override
  String get commonRemove => 'Gỡ bỏ';

  @override
  String get commonApply => 'Áp dụng';

  @override
  String get commonBack => 'Quay lại';

  @override
  String get methodCash => 'Tiền mặt';

  @override
  String get methodBankTransfer => 'Chuyển khoản';

  @override
  String get methodCard => 'Thẻ';

  @override
  String posNoSellableProduct(String code) {
    return 'Không có sản phẩm bán được cho \"$code\"';
  }

  @override
  String get posScanHint => 'Quét hoặc nhập SKU / mã vạch';

  @override
  String get posNotAssigned => 'Bạn chưa được gán vào cửa hàng nào';

  @override
  String get posDrawerClosed => 'Két tiền đang đóng';

  @override
  String get posOpenDrawer => 'Mở két';

  @override
  String get posScanToStart => 'Quét sản phẩm để bắt đầu bán';

  @override
  String get posLess => 'Bớt';

  @override
  String get posMore => 'Thêm';

  @override
  String posLineDiscountTitle(String name) {
    return 'Giảm giá · $name';
  }

  @override
  String get posWalkIn => 'Khách lẻ';

  @override
  String get posItems => 'Hàng hóa';

  @override
  String get posLineDiscounts => 'Giảm giá từng dòng';

  @override
  String get posSubtotal => 'Tạm tính';

  @override
  String get posOrderDiscount => 'Giảm giá đơn hàng';

  @override
  String posOrderDiscountPercent(int value) {
    return 'Giảm giá đơn hàng ($value%)';
  }

  @override
  String get posTotal => 'Tổng cộng';

  @override
  String posInclVat(String rate, String amount) {
    return 'đã gồm VAT $rate%: $amount';
  }

  @override
  String posDiscountApprovedBy(String name) {
    return 'Giảm giá được duyệt bởi $name';
  }

  @override
  String posDiscountNeedsApproval(int percent) {
    return 'Giảm giá trên $percent% cần quản lý duyệt';
  }

  @override
  String get posApprove => 'Duyệt';

  @override
  String get posClear => 'Xóa giỏ';

  @override
  String get posCharge => 'Thanh toán';

  @override
  String posChargeAmount(String amount) {
    return 'Thanh toán $amount';
  }

  @override
  String get paymentNothingToPay => 'Không có gì để thanh toán.';

  @override
  String get paymentSplit => 'Chia nhiều hình thức';

  @override
  String get paymentPaid => 'Đã trả';

  @override
  String get paymentRemaining => 'Còn lại';

  @override
  String get paymentChange => 'Tiền thừa';

  @override
  String get paymentUpdatePrices => 'Cập nhật giá';

  @override
  String get paymentConfirm => 'Xác nhận thanh toán';

  @override
  String get paymentCashReceived => 'Tiền khách đưa';

  @override
  String get paymentRemovePayment => 'Bỏ khoản thanh toán';

  @override
  String get paymentReference => 'Mã tham chiếu (tùy chọn)';

  @override
  String get paymentPricesUpdated =>
      'Đã cập nhật giá. Hãy kiểm tra tổng tiền và xác nhận lại.';

  @override
  String paymentStockLine(String sku, String available) {
    return '$sku: chỉ còn $available';
  }

  @override
  String paymentNotEnoughStock(String lines) {
    return 'Không đủ tồn kho. $lines.';
  }

  @override
  String paymentPricesChanged(String total) {
    return 'Giá đã thay đổi: tổng tiền hiện là $total. Hãy cập nhật giá để tiếp tục.';
  }

  @override
  String paymentRetrySafe(String message) {
    return '$message Hãy xác nhận lại để thử lại — đơn sẽ không bị tính tiền hai lần.';
  }

  @override
  String get paymentIssueNothingToPay =>
      'Không cần thanh toán: tổng tiền bằng 0.';

  @override
  String get paymentIssueAddPayment => 'Hãy thêm một khoản thanh toán.';

  @override
  String get paymentIssueEnterAmount =>
      'Hãy nhập số tiền cho mỗi khoản thanh toán.';

  @override
  String get paymentIssueSingleCash => 'Chỉ dùng một khoản tiền mặt.';

  @override
  String get paymentIssueNonCashTooHigh =>
      'Thanh toán thẻ và chuyển khoản không được vượt quá tổng tiền.';

  @override
  String get paymentIssueNotCovered =>
      'Các khoản thanh toán chưa đủ tổng tiền.';

  @override
  String get paymentIssueNoCashDue =>
      'Không còn tiền mặt phải trả: hãy bỏ khoản tiền mặt.';

  @override
  String receiptPaid(String code) {
    return 'Đã thanh toán · $code';
  }

  @override
  String receiptChange(String amount) {
    return 'Tiền thừa: $amount';
  }

  @override
  String get receiptPrint => 'In';

  @override
  String get receiptPrintFailed => 'Không in được hóa đơn';

  @override
  String get receiptNewSale => 'Đơn mới';

  @override
  String discountOn(String amount) {
    return 'Trên $amount';
  }

  @override
  String get discountPercent => 'Phần trăm';

  @override
  String discountOverLimit(int percent) {
    return 'Trên $percent% — cần quản lý duyệt trước khi thanh toán.';
  }

  @override
  String get approvalTitle => 'Quản lý duyệt';

  @override
  String get approvalExplain =>
      'Quản lý duyệt giảm giá của đơn này như hiện tại. Thay đổi giỏ hàng sau đó cần duyệt lại.';

  @override
  String get approvalManagerEmail => 'Email quản lý';

  @override
  String get customerTitle => 'Khách hàng';

  @override
  String get customerSearchHint => 'Tên hoặc số điện thoại';

  @override
  String get customerNew => 'Khách hàng mới';

  @override
  String get commonReason => 'Lý do';

  @override
  String get commonStore => 'Cửa hàng';

  @override
  String get commonAll => 'Tất cả';

  @override
  String get commonSomethingWentWrong => 'Đã xảy ra lỗi';

  @override
  String get commonDash => '—';

  @override
  String get statusCompleted => 'Hoàn tất';

  @override
  String get statusCancelled => 'Đã hủy';

  @override
  String get ordersSearchHint => 'Mã đơn, tên hoặc số điện thoại khách';

  @override
  String get ordersEmpty => 'Chưa có đơn hàng';

  @override
  String get ordersWalkIn => 'Khách lẻ';

  @override
  String ordersLines(int count) {
    return '$count dòng';
  }

  @override
  String get orderTitle => 'Đơn hàng';

  @override
  String get orderPrintReceipt => 'In hóa đơn';

  @override
  String orderCashier(String name) {
    return 'Thu ngân: $name';
  }

  @override
  String orderCancelledBy(String name, String reason) {
    return 'Hủy bởi $name: $reason';
  }

  @override
  String orderReturnedQty(int count) {
    return 'đã trả $count';
  }

  @override
  String orderInclVat(String amount) {
    return 'đã gồm VAT $amount';
  }

  @override
  String orderPaymentChange(String amount) {
    return 'tiền thừa $amount';
  }

  @override
  String get orderPaymentRefunded => 'đã hoàn tiền';

  @override
  String get orderReturns => 'Trả hàng';

  @override
  String get orderWrittenOff => 'xuất hủy';

  @override
  String get orderNetOfReturns => 'Sau khi trừ trả hàng';

  @override
  String get orderReturnItems => 'Trả hàng';

  @override
  String get orderCancelOrder => 'Hủy đơn';

  @override
  String orderGiveBack(String code, String amount, String method) {
    return '$code: hoàn $amount ($method)';
  }

  @override
  String get orderCancelled => 'Đã hủy đơn';

  @override
  String get orderCancelQuestion => 'Hủy đơn hàng?';

  @override
  String get orderCancelExplain =>
      'Toàn bộ hàng được trả về kho và các khoản thanh toán được đánh dấu đã hoàn. Hãy hoàn tiền cho khách.';

  @override
  String get orderKeep => 'Giữ lại';

  @override
  String get returnTitle => 'Trả hàng';

  @override
  String returnAlreadyReturned(int count) {
    return 'đã trả $count';
  }

  @override
  String get returnRefundPaidBy => 'Hoàn tiền bằng';

  @override
  String get returnRestock => 'Đưa hàng trở lại kệ';

  @override
  String get returnRestockHint => 'Tắt nếu hàng bị hỏng';

  @override
  String returnRetrySafe(String message) {
    return '$message Hãy xác nhận lại để thử lại — sẽ không hoàn tiền hai lần.';
  }

  @override
  String get returnSubmit => 'Trả hàng';

  @override
  String get pdfReceipt => 'Hóa đơn';

  @override
  String pdfTel(String phone) {
    return 'ĐT $phone';
  }

  @override
  String get pdfDate => 'Ngày';

  @override
  String get pdfCashier => 'Thu ngân';

  @override
  String get pdfCustomer => 'Khách hàng';

  @override
  String get pdfCancelled => 'ĐÃ HỦY';

  @override
  String get pdfLineDiscount => 'Giảm giá dòng';

  @override
  String get pdfSubtotal => 'Tạm tính';

  @override
  String get pdfDiscounts => 'Giảm giá';

  @override
  String get pdfTotal => 'TỔNG CỘNG';

  @override
  String get pdfInclVat => 'đã gồm VAT';

  @override
  String pdfReturned(String code) {
    return 'Trả hàng $code';
  }

  @override
  String get pdfThanks => 'Cảm ơn quý khách!';

  @override
  String get commonNote => 'Ghi chú';

  @override
  String get commonQty => 'SL';

  @override
  String get commonUnitCost => 'Giá nhập';

  @override
  String get poTitle => 'Đơn nhập hàng';

  @override
  String poExpected(String date) {
    return 'Dự kiến $date';
  }

  @override
  String poNoteLine(String note) {
    return 'Ghi chú: $note';
  }

  @override
  String poReasonLine(String reason) {
    return 'Lý do: $reason';
  }

  @override
  String poTotalLine(String amount) {
    return 'Tổng $amount';
  }

  @override
  String poLineReceived(int received, int ordered) {
    return 'Đã nhận $received/$ordered';
  }

  @override
  String poLineReturned(int count) {
    return 'Đã trả $count';
  }

  @override
  String get poGoodsReceipts => 'Phiếu nhận hàng';

  @override
  String get poReturnedToSupplier => 'Đã trả nhà cung cấp';

  @override
  String get poReturnGoods => 'Trả hàng';

  @override
  String get poPlace => 'Đặt hàng';

  @override
  String get poPlaced => 'Đã đặt đơn nhập hàng';

  @override
  String get poReceiveGoods => 'Nhận hàng';

  @override
  String get poCancelled => 'Đã hủy đơn nhập hàng';

  @override
  String get poCloseOrder => 'Đóng đơn';

  @override
  String get poCloseQuestion => 'Đóng đơn? Phần còn lại sẽ không được nhận.';

  @override
  String get poClosed => 'Đã đóng đơn nhập hàng';

  @override
  String receiveOnlyLeft(String sku, int count) {
    return '$sku: chỉ còn $count để nhận';
  }

  @override
  String get receiveEnterOne => 'Hãy nhập ít nhất một số lượng đã nhận';

  @override
  String receiveExpected(String name, int count) {
    return '$name\\nDự kiến $count';
  }

  @override
  String get receiveSubmit => 'Nhận';

  @override
  String get returnGoodsTitle => 'Trả hàng cho nhà cung cấp';

  @override
  String returnGoodsOnlyCan(String sku, int count) {
    return '$sku: chỉ trả được $count';
  }

  @override
  String get returnGoodsEnterOne => 'Hãy nhập ít nhất một số lượng cần trả';

  @override
  String get returnGoodsSayWhy => 'Hãy nêu lý do trả hàng';

  @override
  String returnGoodsCredited(String code, String amount) {
    return '$code: ghi có $amount';
  }

  @override
  String returnGoodsCanReturn(String name, int count) {
    return '$name\\nTrả được $count';
  }

  @override
  String get poStatusDraft => 'Nháp';

  @override
  String get poStatusOrdered => 'Đã đặt';

  @override
  String get poStatusPartiallyReceived => 'Nhận một phần';

  @override
  String get poStatusReceived => 'Đã nhận';

  @override
  String get poStatusCancelled => 'Đã hủy';

  @override
  String get poStatusClosed => 'Đã đóng';

  @override
  String get ledgerGoodsReceived => 'Nhận hàng';

  @override
  String get ledgerGoodsReturned => 'Trả hàng';

  @override
  String get ledgerPayment => 'Thanh toán';

  @override
  String get commonSaveDraft => 'Lưu nháp';

  @override
  String get poReceivingStore => 'Cửa hàng nhận';

  @override
  String get poWaiting => 'Đang chờ';

  @override
  String get poNew => 'Đơn mới';

  @override
  String get poNoDeliveries => 'Không có hàng chờ nhận';

  @override
  String get poNoOrders => 'Chưa có đơn nhập hàng';

  @override
  String get poNewTitle => 'Đơn nhập hàng mới';

  @override
  String get poEditTitle => 'Sửa đơn nhập hàng';

  @override
  String poNotTracked(String name) {
    return '$name: không theo dõi tồn kho';
  }

  @override
  String poNoProduct(String code) {
    return 'Không có sản phẩm cho \"$code\"';
  }

  @override
  String get poChooseSupplier =>
      'Hãy chọn nhà cung cấp và thêm ít nhất một dòng';

  @override
  String get poLineNeeds => 'Mỗi dòng cần số lượng và giá nhập';

  @override
  String poSaveChanges(String amount) {
    return 'Lưu thay đổi · $amount';
  }

  @override
  String poSaveDraftAmount(String amount) {
    return 'Lưu nháp · $amount';
  }

  @override
  String get poCannotLoadSuppliers => 'Không tải được nhà cung cấp';

  @override
  String get poSupplier => 'Nhà cung cấp';

  @override
  String get poExpectedOptional => 'Ngày giao dự kiến (không bắt buộc)';

  @override
  String get poSkuOrBarcode => 'SKU hoặc mã vạch';

  @override
  String get poRemoveLine => 'Xóa dòng';

  @override
  String get poOnlyDraft => 'Chỉ sửa được đơn nhập hàng ở trạng thái nháp.';

  @override
  String get supplierSearchHint =>
      'Tên, người liên hệ, điện thoại hoặc mã số thuế';

  @override
  String get supplierPayablesTooltip => 'Công nợ nhà cung cấp';

  @override
  String get supplierNewTooltip => 'Nhà cung cấp mới';

  @override
  String get supplierEmpty => 'Không tìm thấy nhà cung cấp';

  @override
  String get supplierInactive => 'Ngừng hoạt động';

  @override
  String get supplierAccount => 'Tài khoản công nợ';

  @override
  String get supplierNewTitle => 'Nhà cung cấp mới';

  @override
  String get supplierEditTitle => 'Sửa nhà cung cấp';

  @override
  String get supplierContact => 'Người liên hệ';

  @override
  String get supplierPhone => 'Điện thoại';

  @override
  String get supplierTaxCode => 'Mã số thuế';

  @override
  String get supplierAddress => 'Địa chỉ';

  @override
  String get supplierActive => 'Đang hoạt động';

  @override
  String supplierRequired(String field) {
    return '$field là bắt buộc';
  }

  @override
  String get payablesEmpty => 'Chưa nhận hàng từ nhà cung cấp nào';

  @override
  String get payablesTotalOwed => 'Tổng nợ';

  @override
  String payablesSummary(String received, String paid) {
    return 'Đã nhận $received · đã trả $paid';
  }

  @override
  String payablesSummaryReturned(
    String received,
    String paid,
    String returned,
  ) {
    return 'Đã nhận $received · đã trả $paid · trả hàng $returned';
  }

  @override
  String get accountPaid => 'Đã thanh toán';

  @override
  String get accountOwed => 'Còn nợ';

  @override
  String get accountRecordPayment => 'Ghi nhận thanh toán';

  @override
  String get accountLedger => 'Sổ chi tiết';

  @override
  String get accountNothingYet => 'Chưa có giao dịch';

  @override
  String accountVoided(String reason) {
    return 'đã hủy: $reason';
  }

  @override
  String get accountVoid => 'Hủy khoản';

  @override
  String payTitle(String name) {
    return 'Thanh toán cho $name';
  }

  @override
  String payEditTitle(String code) {
    return 'Sửa khoản thanh toán $code';
  }

  @override
  String payEnterAmount(String amount) {
    return 'Nhập số tiền tối đa $amount';
  }

  @override
  String payOwed(String amount) {
    return 'Còn nợ $amount';
  }

  @override
  String get payPaidBy => 'Thanh toán bằng';

  @override
  String get payConfirm => 'Thanh toán';

  @override
  String voidTitle(String code) {
    return 'Hủy $code?';
  }

  @override
  String get voidExplain =>
      'Khoản thanh toán vẫn nằm trong sổ, được gạch bỏ, và số tiền được tính là còn nợ trở lại.';

  @override
  String voidDone(String code) {
    return 'Đã hủy $code';
  }

  @override
  String get commonApplyNow => 'Áp dụng';

  @override
  String get stockSearchHint => 'Tên, SKU hoặc mã vạch';

  @override
  String get stockLowStock => 'Sắp hết hàng';

  @override
  String get stockEmpty => 'Không có tồn kho';

  @override
  String get stockInactive => 'Ngừng bán';

  @override
  String get ledgerTitle => 'Biến động kho';

  @override
  String get ledgerAdjust => 'Điều chỉnh';

  @override
  String get ledgerAdjustTitle => 'Điều chỉnh tồn kho';

  @override
  String get ledgerEmpty => 'Chưa có biến động kho';

  @override
  String moveTypeOther(String type) {
    return '$type';
  }

  @override
  String get moveTypePurchase => 'Nhập hàng';

  @override
  String get moveTypeSale => 'Bán hàng';

  @override
  String get moveTypeSaleReturn => 'Khách trả hàng';

  @override
  String get moveTypeAdjustmentIn => 'Điều chỉnh tăng';

  @override
  String get moveTypeAdjustmentOut => 'Điều chỉnh giảm';

  @override
  String get moveTypeTransferIn => 'Chuyển kho vào';

  @override
  String get moveTypeTransferOut => 'Chuyển kho ra';

  @override
  String get moveTypePurchaseReturn => 'Trả hàng nhà cung cấp';

  @override
  String adjustInStock(int count) {
    return 'Tồn kho: $count';
  }

  @override
  String get adjustModeAdd => 'Thêm';

  @override
  String get adjustModeRemove => 'Bớt';

  @override
  String get adjustModeCount => 'Kiểm đếm';

  @override
  String get adjustCountedQty => 'Số lượng kiểm đếm';

  @override
  String get adjustQuantity => 'Số lượng';

  @override
  String adjustAfter(int count) {
    return 'Sau khi: $count';
  }

  @override
  String get adjustEnterQty => 'Nhập số lượng';

  @override
  String get adjustGreaterThanZero => 'Phải lớn hơn 0';

  @override
  String get adjustSameAsCurrent => 'Bằng tồn kho hiện tại';

  @override
  String adjustOnlyInStock(int count) {
    return 'Chỉ còn $count trong kho.';
  }

  @override
  String get reasonOpening => 'Tồn đầu kỳ';

  @override
  String get reasonCount => 'Kiểm kho';

  @override
  String get reasonDamage => 'Hư hỏng';

  @override
  String get reasonLoss => 'Mất / trộm';

  @override
  String get reasonFound => 'Tìm thấy';

  @override
  String get reasonOther => 'Khác';

  @override
  String get transferStatusInTransit => 'Đang vận chuyển';

  @override
  String get transferStatusReceived => 'Đã nhận';

  @override
  String get transferStatusCancelled => 'Đã hủy';

  @override
  String get transfersSendStock => 'Chuyển hàng đi';

  @override
  String get transfersIncoming => 'Hàng đến';

  @override
  String get transfersOutgoing => 'Hàng đi';

  @override
  String get transfersEmpty => 'Chưa có phiếu chuyển kho';

  @override
  String transfersRoute(String from, String to, int count) {
    return '$from → $to · $count dòng';
  }

  @override
  String get transferTitle => 'Chuyển kho';

  @override
  String transferSentBy(String name) {
    return 'Gửi bởi $name';
  }

  @override
  String transferReceivingNote(String note) {
    return 'Ghi chú nhận hàng: $note';
  }

  @override
  String transferLineSent(int count) {
    return 'Đã gửi $count';
  }

  @override
  String transferLineReceived(int received, int sent) {
    return 'Đã nhận $received/$sent';
  }

  @override
  String get transferReceive => 'Nhận hàng';

  @override
  String get transferCancel => 'Hủy phiếu chuyển';

  @override
  String get transferCancelQuestion => 'Hủy phiếu chuyển kho?';

  @override
  String get transferCancelExplain =>
      'Toàn bộ số lượng đã gửi sẽ quay về cửa hàng này.';

  @override
  String get transferCancelled => 'Đã hủy phiếu chuyển';

  @override
  String get transferReceiveTitle => 'Nhận hàng chuyển đến';

  @override
  String transferCannotExceed(int count) {
    return 'Không được vượt quá $count';
  }

  @override
  String get transferConfirmReceipt => 'Xác nhận đã nhận';

  @override
  String get sendTitle => 'Chuyển hàng đi';

  @override
  String get sendSubmit => 'Gửi';

  @override
  String get sendCannotLoadStores => 'Không tải được danh sách cửa hàng';

  @override
  String get sendTo => 'Gửi đến';

  @override
  String get sendChooseDestination =>
      'Hãy chọn nơi nhận và thêm ít nhất một dòng';

  @override
  String sendOnlyInStock(String sku, int count) {
    return '$sku: chỉ còn $count trong kho';
  }

  @override
  String get cashMovePayIn => 'Nộp vào két';

  @override
  String get cashMovePayOut => 'Chi ra từ két';

  @override
  String get cashClosedTitle => 'Két đang đóng';

  @override
  String get cashClosedHint =>
      'Hãy mở két với số tiền mặt ban đầu để theo dõi mọi giao dịch tiền mặt.';

  @override
  String get cashOpenDrawer => 'Mở két';

  @override
  String cashOpenedLine(String code, String time) {
    return '$code · mở lúc $time';
  }

  @override
  String cashOpenedLineBy(String code, String time, String name) {
    return '$code · mở lúc $time bởi $name';
  }

  @override
  String get cashExpectedInDrawer => 'Dự kiến trong két';

  @override
  String get cashInOut => 'Thu / chi tiền mặt';

  @override
  String get cashCloseDrawer => 'Đóng két';

  @override
  String get cashInAndOut => 'Thu và chi tiền mặt';

  @override
  String get cashOpeningFloat => 'Tiền đầu ca';

  @override
  String cashSalesAll(int count) {
    return 'Bán tiền mặt (tổng $count đơn)';
  }

  @override
  String get cashGivenBackCancelled => 'Hoàn lại cho đơn đã hủy';

  @override
  String get cashRefundedReturns => 'Hoàn cho hàng trả';

  @override
  String get cashPaidIn => 'Nộp vào';

  @override
  String get cashPaidOut => 'Chi ra';

  @override
  String cashNotInDrawer(String card, String transfer) {
    return 'Không nằm trong két: thẻ $card · chuyển khoản $transfer';
  }

  @override
  String get cashNoClosed => 'Chưa có ca nào đã đóng';

  @override
  String get cashClosedShifts => 'Các ca đã đóng';

  @override
  String cashCounted(String amount) {
    return 'đã đếm $amount';
  }

  @override
  String get cashBalanced => 'Khớp';

  @override
  String cashShort(String amount) {
    return 'Thiếu $amount';
  }

  @override
  String cashOver(String amount) {
    return 'Thừa $amount';
  }

  @override
  String get cashShiftTitle => 'Ca làm việc';

  @override
  String cashOpenedAt(String time) {
    return 'Mở lúc $time';
  }

  @override
  String cashOpenedAtBy(String time, String name) {
    return 'Mở lúc $time bởi $name';
  }

  @override
  String cashClosedAt(String time) {
    return 'Đóng lúc $time';
  }

  @override
  String cashClosedAtBy(String time, String name) {
    return 'Đóng lúc $time bởi $name';
  }

  @override
  String get cashCashSales => 'Bán tiền mặt';

  @override
  String get cashGivenBackShort => 'Hoàn lại (đã hủy)';

  @override
  String get cashRefundedShort => 'Hoàn (trả hàng)';

  @override
  String get cashExpected => 'Dự kiến';

  @override
  String get cashCountedLabel => 'Đã đếm';

  @override
  String get cashOpenDialogTitle => 'Mở két tiền';

  @override
  String get cashFloatLabel => 'Tiền mặt trong két lúc này (tiền đầu ca)';

  @override
  String get cashNoteOptional => 'Ghi chú (không bắt buộc)';

  @override
  String get cashOpenSubmit => 'Mở';

  @override
  String get cashMovementTitle => 'Thu hoặc chi tiền mặt';

  @override
  String cashMovementTooMuch(String amount) {
    return 'Két đang có $amount; không thể chi nhiều hơn.';
  }

  @override
  String get cashMovementReasonHint =>
      'ví dụ: nộp ngân hàng, lấy thêm tiền lẻ từ két sắt';

  @override
  String get cashCloseDialogTitle => 'Đóng két tiền';

  @override
  String cashExpectedInDrawerValue(String amount) {
    return 'Dự kiến trong két: $amount';
  }

  @override
  String get cashCountedCash => 'Tiền mặt đã đếm';

  @override
  String cashShortBy(String amount) {
    return 'Thiếu $amount';
  }

  @override
  String cashOverBy(String amount) {
    return 'Thừa $amount';
  }

  @override
  String get cashWhyDifferent => 'Vì sao có chênh lệch?';

  @override
  String get cashCloseSubmit => 'Đóng két';

  @override
  String get reportsExportCsv => 'Xuất CSV';

  @override
  String get reportsMyExports => 'Các file đã xuất';

  @override
  String get reportsExportQueued =>
      'Đã xếp hàng xuất file. Chúng tôi sẽ báo khi xong.';

  @override
  String get reportsView => 'Xem';

  @override
  String get reportsTabSales => 'Bán hàng';

  @override
  String get reportsTabPurchases => 'Nhập hàng';

  @override
  String get reportsTabStock => 'Tồn kho';

  @override
  String get repRevenue => 'Doanh thu';

  @override
  String get repNetOfVat => 'Chưa gồm VAT';

  @override
  String get repGrossProfit => 'Lợi nhuận gộp';

  @override
  String get repOrders => 'Đơn hàng';

  @override
  String get repAverageOrder => 'Giá trị đơn trung bình';

  @override
  String get repDiscounts => 'Giảm giá';

  @override
  String get repCancelled => 'Đã hủy';

  @override
  String get repReturned => 'Trả hàng';

  @override
  String get repRevenueAfterReturns => 'Doanh thu sau trả hàng';

  @override
  String get repProfitAfterReturns => 'Lợi nhuận sau trả hàng';

  @override
  String repCostMissing(int count) {
    return '$count dòng được bán trước khi có giá vốn: lợi nhuận của chúng bị tính cao hơn thực tế.';
  }

  @override
  String get repByDay => 'Theo ngày';

  @override
  String get repBestSellers => 'Bán chạy nhất';

  @override
  String get repNoSales => 'Không có doanh thu trong kỳ này';

  @override
  String repSold(String sku, int count) {
    return '$sku · đã bán $count';
  }

  @override
  String get repByCashier => 'Theo thu ngân';

  @override
  String get repPayments => 'Thanh toán';

  @override
  String get repReceived => 'Đã nhận';

  @override
  String get repReceipts => 'Phiếu nhận';

  @override
  String get repOpenOrders => 'Đơn đang mở';

  @override
  String get repStillExpected => 'Còn chờ nhận';

  @override
  String get repBySupplier => 'Theo nhà cung cấp';

  @override
  String get repNothingReceived => 'Không nhận hàng trong kỳ này';

  @override
  String repReceiptsCount(int count) {
    return '$count phiếu nhận';
  }

  @override
  String get repStockValueCost => 'Giá trị tồn kho (giá vốn)';

  @override
  String get repUnits => 'Số lượng';

  @override
  String get repProducts => 'Sản phẩm';

  @override
  String get repOutOfStock => 'Hết hàng';

  @override
  String get repLowStock => 'Sắp hết hàng';

  @override
  String repStockCostMissing(int count) {
    return '$count sản phẩm trong kho chưa có giá vốn và được tính 0 vào giá trị.';
  }

  @override
  String get repNothingBelow => 'Không có gì dưới ngưỡng';

  @override
  String dashToday(String date) {
    return 'Hôm nay · $date';
  }

  @override
  String dashSoldReturned(String sold, String returned) {
    return 'đã bán $sold · trả $returned';
  }

  @override
  String dashAvg(String amount) {
    return 'TB $amount';
  }

  @override
  String get dashStockValue => 'Giá trị tồn kho';

  @override
  String get dashLast7 => '7 ngày qua';

  @override
  String get dashBestToday => 'Bán chạy hôm nay';

  @override
  String get dashNeedsAttention => 'Cần chú ý';

  @override
  String dashBarTooltip(String date, String amount, int count) {
    return '$date: $amount · $count đơn';
  }

  @override
  String get dashNoSalesToday => 'Hôm nay chưa có đơn nào';

  @override
  String dashLowOnStock(int count) {
    return '$count sản phẩm sắp hết hàng';
  }

  @override
  String dashOutOfStock(int count) {
    return '$count sản phẩm đã hết hàng';
  }

  @override
  String dashDeliveriesWaiting(int count) {
    return '$count lô hàng đang chờ';
  }

  @override
  String dashCancelledToday(int count) {
    return '$count đơn đã hủy hôm nay';
  }

  @override
  String get dashNothingAttention => 'Không có gì cần chú ý';

  @override
  String get dashCannotLoad => 'Không tải được bảng điều khiển';

  @override
  String get dashCannotLoadToday => 'Không tải được doanh số hôm nay';

  @override
  String dashOrdersAvg(int count, String amount) {
    return '$count đơn · trung bình $amount';
  }

  @override
  String dashSoldReturnedCap(String sold, String returned) {
    return 'Đã bán $sold · trả $returned';
  }

  @override
  String dashGrossProfit(String amount) {
    return 'Lợi nhuận gộp $amount';
  }

  @override
  String dashStockValueLine(String amount) {
    return 'Giá trị tồn kho $amount';
  }

  @override
  String dashLowStockCount(int count) {
    return '$count sắp hết hàng';
  }

  @override
  String get commonDescription => 'Mô tả';

  @override
  String get commonNone => 'Không có';

  @override
  String get commonDeleteTooltip => 'Xóa';

  @override
  String get nameRequired => 'Tên là bắt buộc';

  @override
  String get skuRequired => 'SKU là bắt buộc';

  @override
  String get priceRequired => 'Giá bán là bắt buộc';

  @override
  String get catTitleCategories => 'Danh mục';

  @override
  String get catTitleBrands => 'Thương hiệu';

  @override
  String get catTitleUnits => 'Đơn vị tính';

  @override
  String get catNewCategory => 'Danh mục mới';

  @override
  String get catNewBrand => 'Thương hiệu mới';

  @override
  String get catNewUnit => 'Đơn vị tính mới';

  @override
  String get catEditCategory => 'Sửa danh mục';

  @override
  String get catEditBrand => 'Sửa thương hiệu';

  @override
  String get catEditUnit => 'Sửa đơn vị tính';

  @override
  String get catSearchCategories => 'Tìm danh mục';

  @override
  String get catSearchBrands => 'Tìm thương hiệu';

  @override
  String get catSearchUnits => 'Tìm đơn vị tính';

  @override
  String get catEmptyCategories => 'Chưa có danh mục';

  @override
  String get catEmptyBrands => 'Chưa có thương hiệu';

  @override
  String get catEmptyUnits => 'Chưa có đơn vị tính';

  @override
  String get catDeleteCategory => 'Xóa danh mục?';

  @override
  String get catDeleteBrand => 'Xóa thương hiệu?';

  @override
  String get catDeleteUnit => 'Xóa đơn vị tính?';

  @override
  String catWillBeRemoved(String name) {
    return '\"$name\" sẽ bị xóa.';
  }

  @override
  String get prodFixFields => 'Vui lòng sửa các trường được đánh dấu.';

  @override
  String get prodDeleteQ => 'Xóa sản phẩm?';

  @override
  String prodDeleteBody(String name) {
    return '\"$name\" sẽ bị xóa khỏi danh mục hàng.';
  }

  @override
  String get prodEditTitle => 'Sửa sản phẩm';

  @override
  String get prodNewTitle => 'Sản phẩm mới';

  @override
  String get prodSku => 'SKU (biến thể mặc định)';

  @override
  String get prodBarcode => 'Mã vạch (EAN/UPC hoặc nội bộ, không bắt buộc)';

  @override
  String get prodPrice => 'Giá bán (VND, biến thể mặc định)';

  @override
  String get prodCost => 'Giá vốn (VND, không bắt buộc)';

  @override
  String get prodVat => 'VAT (đã gồm trong giá)';

  @override
  String get prodCategory => 'Danh mục';

  @override
  String get prodBrand => 'Thương hiệu';

  @override
  String get prodUnit => 'Đơn vị tính';

  @override
  String get prodTrack => 'Theo dõi tồn kho';

  @override
  String get prodNewTooltip => 'Sản phẩm mới';

  @override
  String get prodSearchHint => 'Tìm theo tên hoặc SKU';

  @override
  String get prodEmpty => 'Không tìm thấy sản phẩm';

  @override
  String prodVariantsCount(int count) {
    return '$count biến thể';
  }

  @override
  String get prodVariants => 'Biến thể';

  @override
  String get prodAddVariant => 'Thêm biến thể';

  @override
  String get prodCannotLoadVariants => 'Không tải được biến thể';

  @override
  String get prodDefault => 'Mặc định';

  @override
  String get prodDeleteVariantTip => 'Xóa biến thể';

  @override
  String get prodDeleteVariantQ => 'Xóa biến thể?';

  @override
  String prodDeleteVariantBody(String name, String sku) {
    return '\"$name\" ($sku) sẽ bị xóa.';
  }

  @override
  String get varNewTitle => 'Biến thể mới';

  @override
  String get varEditTitle => 'Sửa biến thể';

  @override
  String get varName => 'Tên (ví dụ: Chai 1,5L)';

  @override
  String get varBarcode => 'Mã vạch (không bắt buộc)';

  @override
  String get varPrice => 'Giá bán (VND)';

  @override
  String get varDefault => 'Biến thể mặc định';

  @override
  String get varDefaultHint =>
      'Hãy chọn biến thể khác làm mặc định để thay đổi';

  @override
  String get custNewTooltip => 'Khách hàng mới';

  @override
  String get custNewTitle => 'Khách hàng mới';

  @override
  String get custEditTitle => 'Sửa khách hàng';

  @override
  String get custSearchHint => 'Tên, số điện thoại hoặc email';

  @override
  String get custEmpty => 'Không tìm thấy khách hàng';

  @override
  String get custHistoryTip => 'Lịch sử mua hàng';

  @override
  String get custDeleteQ => 'Xóa khách hàng?';

  @override
  String get custNoPurchases => 'Chưa có giao dịch mua';

  @override
  String custReturnedAmt(String amount) {
    return 'đã trả $amount';
  }

  @override
  String get custSpent => 'Đã chi';

  @override
  String get custAverage => 'Trung bình';

  @override
  String custLastPurchase(String time) {
    return 'Mua gần nhất $time';
  }

  @override
  String custReturnedCap(String amount) {
    return 'Đã trả hàng $amount';
  }

  @override
  String custCancelledCount(int count) {
    return '$count đã hủy';
  }

  @override
  String get roleSuperAdmin => 'Quản trị tối cao';

  @override
  String get roleOwner => 'Chủ cửa hàng';

  @override
  String get roleManager => 'Quản lý';

  @override
  String get roleCashier => 'Thu ngân';

  @override
  String get roleWarehouse => 'Thủ kho';

  @override
  String staffEditTitle(String name) {
    return 'Sửa $name';
  }

  @override
  String get staffNewTitle => 'Người dùng mới';

  @override
  String get staffEmailLogin => 'Email (đăng nhập)';

  @override
  String get staffNewPasswordOptional => 'Mật khẩu mới (không bắt buộc)';

  @override
  String get staffPassword => 'Mật khẩu';

  @override
  String get staffPasswordKeep =>
      'Để trống để giữ mật khẩu hiện tại. Mật khẩu mới sẽ đăng xuất người dùng trên mọi thiết bị.';

  @override
  String get staffPasswordMin => 'Ít nhất 8 ký tự';

  @override
  String get staffRoles => 'Vai trò';

  @override
  String get staffStores => 'Cửa hàng';

  @override
  String get staffOwnersAllStores =>
      'Chủ cửa hàng tự động truy cập mọi cửa hàng.';

  @override
  String get staffInactiveHint =>
      'Người dùng ngừng hoạt động không đăng nhập được và bị đăng xuất khỏi mọi thiết bị.';

  @override
  String get staffNewTooltip => 'Người dùng mới';

  @override
  String get staffSearchHint => 'Tên hoặc email';

  @override
  String get staffEmpty => 'Không tìm thấy người dùng';

  @override
  String get staffAllStores => 'mọi cửa hàng';

  @override
  String get staffDeactivate => 'Ngừng hoạt động';

  @override
  String get staffActivate => 'Kích hoạt lại';

  @override
  String staffWasDeactivated(String name) {
    return 'Đã ngừng hoạt động $name';
  }

  @override
  String staffActiveAgain(String name) {
    return '$name đã hoạt động trở lại';
  }

  @override
  String get staffDeleteQ => 'Xóa người dùng?';

  @override
  String staffDeleteBody(String name) {
    return '\"$name\" sẽ bị xóa. Người dùng đã có đơn hàng hoặc chứng từ không thể xóa: hãy ngừng hoạt động tài khoản.';
  }

  @override
  String get auditSearchHint => 'Tìm trong mô tả';

  @override
  String get auditEvent => 'Sự kiện';

  @override
  String get auditAllEvents => 'Mọi sự kiện';

  @override
  String get auditEmpty => 'Chưa ghi nhận hoạt động';

  @override
  String get auditSystem => 'Hệ thống';

  @override
  String auditIp(String ip) {
    return 'IP $ip';
  }

  @override
  String get auditBefore => 'Trước';

  @override
  String get auditAfter => 'Sau';

  @override
  String get auditContext => 'Ngữ cảnh';

  @override
  String get exportsEmpty =>
      'Chưa có file xuất. Hãy dùng nút xuất ở màn Báo cáo.';

  @override
  String exportsRows(int count) {
    return '$count dòng';
  }

  @override
  String get exportsCannotOpen => 'Không mở được file tải về';

  @override
  String get exportStatusPending => 'Đang chờ';

  @override
  String get exportStatusProcessing => 'Đang chuẩn bị';

  @override
  String get exportStatusReady => 'Sẵn sàng';

  @override
  String get exportStatusFailed => 'Thất bại';

  @override
  String get exportKindOrders => 'Đơn hàng';

  @override
  String get exportKindPurchaseOrders => 'Đơn nhập hàng';

  @override
  String get exportKindStock => 'Tồn kho';

  @override
  String get notifMarkAllRead => 'Đánh dấu đã đọc hết';

  @override
  String get notifEmpty => 'Không có thông báo';

  @override
  String offlineBannerWaiting(int count) {
    return '$count đơn lưu trên máy này, đang chờ đồng bộ';
  }

  @override
  String offlineBannerFailed(int count) {
    return '$count đơn bị máy chủ từ chối — chạm để xem';
  }

  @override
  String get offlineSyncNow => 'Đồng bộ ngay';

  @override
  String get offlineSyncing => 'Đang đồng bộ…';

  @override
  String get offlineWebWarning =>
      'Đừng xóa dữ liệu trình duyệt này khi các đơn chưa đồng bộ.';

  @override
  String get offlineReceiptNote =>
      'Đã lưu trên máy này. Đơn sẽ được gửi lên máy chủ khi có kết nối lại.';

  @override
  String get offlineRefusedApproval =>
      'Giảm giá vượt mức cần quản lý duyệt, mà việc này cần có mạng. Hãy giảm bớt hoặc kết nối mạng.';

  @override
  String offlineRefusedTooMany(int max) {
    return 'Đã có $max đơn chờ trên máy này. Hãy kết nối mạng để đồng bộ trước khi bán tiếp.';
  }

  @override
  String offlineRefusedTooOld(int hours) {
    return 'Có đơn chờ quá $hours giờ. Hãy kết nối mạng để đồng bộ trước khi bán tiếp.';
  }

  @override
  String get offlineRefusedNotSignedIn =>
      'Hãy đăng nhập và chọn cửa hàng trước khi bán.';

  @override
  String get offlinePageTitle => 'Đơn bán offline';

  @override
  String get offlineWaitingTitle => 'Đang chờ đồng bộ';

  @override
  String get offlineRefusedTitle => 'Máy chủ từ chối';

  @override
  String get offlineEmpty => 'Không có đơn nào chờ. Mọi đơn đã lên máy chủ.';

  @override
  String get offlineRetry => 'Thử lại';

  @override
  String get offlineDiscard => 'Bỏ đơn';

  @override
  String get offlineDiscardTitle => 'Bỏ đơn này?';

  @override
  String get offlineDiscardBody =>
      'Khách đã thanh toán. Chỉ bỏ đơn sau khi bạn đã xử lý bằng cách khác.';

  @override
  String offlineSoldAt(String time) {
    return 'Bán lúc $time';
  }

  @override
  String offlineCatalogSize(int count) {
    return '$count sản phẩm lưu sẵn để bán offline';
  }

  @override
  String offlineOfflineScanMiss(String code) {
    return '\"$code\" không có trong danh mục offline của máy này';
  }

  @override
  String get navReviews => 'Cần kiểm tra';

  @override
  String get reviewsEmpty => 'Không có đơn nào cần kiểm tra';

  @override
  String get customerOfflineList =>
      'Đang offline: danh sách khách lưu trên máy';

  @override
  String orderSoldOffline(String time) {
    return 'Bán offline, đồng bộ lúc $time';
  }

  @override
  String orderReviewedBy(String user, String time) {
    return '$user đã kiểm tra lúc $time';
  }

  @override
  String get orderMarkReviewed => 'Đánh dấu đã kiểm tra';

  @override
  String get orderReviewNote => 'Ghi chú (không bắt buộc)';

  @override
  String get orderReviewed => 'Đã kiểm tra đơn';

  @override
  String get flagNegativeStock => 'Tồn kho bị âm';

  @override
  String get flagPriceChanged => 'Giá đã đổi sau khi bán';

  @override
  String get flagItemUnavailable => 'Mặt hàng đã ngừng bán';

  @override
  String get flagCustomerUnavailable => 'Khách hàng không còn hoạt động';

  @override
  String get flagClockAhead => 'Đồng hồ máy bán chạy nhanh';

  @override
  String get flagClockSkewMinor => 'Đồng hồ máy bán lệch';

  @override
  String get flagClockSkewMajor => 'Đồng hồ máy bán lệch nhiều';

  @override
  String get phoneInvalid => 'Nhập số điện thoại hợp lệ';

  @override
  String get customerSavedWithSale =>
      'Được lưu cùng đơn này và gửi đi khi có mạng lại.';

  @override
  String get flagCustomerMatched => 'Số điện thoại thuộc khách có tên khác';

  @override
  String get navOnlineOrders => 'Đơn web';

  @override
  String get webOrderWaiting => 'Đang chờ';

  @override
  String get webOrderSold => 'Đã bán';

  @override
  String get webOrderCancelled => 'Đã huỷ';

  @override
  String get webOrdersEmpty => 'Chưa có đơn web';

  @override
  String get webOrderCash => 'Tiền mặt khi nhận';

  @override
  String get webOrderTransferWaiting => 'Chưa thấy chuyển khoản';

  @override
  String get webOrderTransferReceived => 'Đã nhận chuyển khoản';

  @override
  String get webOrderDelivery => 'Giao hàng';

  @override
  String get webOrderPickup => 'Nhận tại quầy';

  @override
  String get webOrderFee => 'Phí giao hàng';

  @override
  String get pdfTotalWithDelivery => 'Tổng gồm phí giao';

  @override
  String get repDeliveryFees => 'Phí giao hàng (đơn web)';

  @override
  String webOrderHeldUntil(String time) {
    return 'Giữ hàng đến $time';
  }

  @override
  String get webOrderConfirmTransfer => 'Xác nhận chuyển khoản';

  @override
  String get webOrderConfirmTransferHint =>
      'Kiểm tra tài khoản ngân hàng trước. Đơn đã trả tiền được giữ hàng đến khi bạn xử lý.';

  @override
  String get webOrderSell => 'Giao hàng và ghi đơn bán';

  @override
  String get webOrderSellHint =>
      'Bấm khi khách đã nhận hàng và trả tiền: ghi đơn bán và trừ kho.';

  @override
  String get webOrderCancel => 'Huỷ đơn web';

  @override
  String get webOrderReason => 'Lý do';

  @override
  String get webOrderRefundByHand =>
      'Đơn này đã trả tiền: bạn cần tự chuyển trả cho khách.';

  @override
  String get navStockConflicts => 'Đối soát tồn';

  @override
  String get flagHeldStockTaken => 'Lấy vào hàng giữ cho đơn web';

  @override
  String get webOrderOverdue => 'Đã trả, quá hạn';

  @override
  String get webOrderRefundDue => 'Cần hoàn tiền';

  @override
  String get webOrderRefunded => 'Đã hoàn tiền';

  @override
  String get webOrderLateTransfer => 'Tiền đã vào sau khi huỷ';

  @override
  String get webOrderLateTransferHint =>
      'Chỉ ghi nhận khi đã thấy tiền trong tài khoản. Đơn sẽ vào danh sách cần hoàn tiền.';

  @override
  String get webOrderRecordRefund => 'Ghi nhận hoàn tiền';

  @override
  String get webOrderRefundByBank => 'Chuyển khoản';

  @override
  String get webOrderRefundByCash => 'Tiền mặt từ két';

  @override
  String get webOrderRefundNote => 'Ghi chú (mã giao dịch)';

  @override
  String get conflictsEmpty => 'Không có gì cần đối soát';

  @override
  String get conflictOversold => 'Bán offline: tồn bị âm';

  @override
  String get conflictTookHeld => 'Bán offline lấy vào hàng đang giữ';

  @override
  String get conflictLatePayment => 'Tiền vào trễ: hàng đã hết';

  @override
  String conflictShortNow(int count) {
    return 'còn thiếu: $count';
  }

  @override
  String get conflictResolve => 'Xử lý xong';

  @override
  String get conflictResolveHint =>
      'Trước hết kiểm kho, nhập hàng hoặc huỷ bớt đơn web đến khi hết thiếu.';

  @override
  String get conflictNote => 'Đã làm gì';
}
