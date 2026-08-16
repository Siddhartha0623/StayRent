import 'dart:async';

import 'package:razorpay_flutter/razorpay_flutter.dart';

/// Thin wrapper around the Razorpay checkout SDK. Server-side order creation
/// and payment verification happen in the API; this only opens the gateway
/// with the order id we were issued and reports the outcome.
class RazorpayService {
  Razorpay? _razorpay;

  Future<void> checkout({
    required String key,
    required String orderId,
    required int amountPaise,
    required String currency,
    required String description,
  }) async {
    _razorpay = Razorpay();
    final completer = Completer<void>();

    _razorpay!.on(Razorpay.EVENT_PAYMENT_SUCCESS, (response) {
      if (!completer.isCompleted) completer.complete();
    });
    _razorpay!.on(Razorpay.EVENT_PAYMENT_ERROR, (response) {
      if (completer.isCompleted) return;
      final code = response is PaymentFailureResponse ? response.code : null;
      completer.completeError(Exception(code == Razorpay.PAYMENT_CANCELLED
          ? 'Payment cancelled.'
          : 'Payment failed. Please try again.'));
    });

    _razorpay!.open({
      'key': key,
      'order_id': orderId,
      'amount': amountPaise,
      'currency': currency,
      'name': 'StayRent',
      'description': description,
    });

    return completer.future;
  }

  void close() {
    _razorpay?.clear();
    _razorpay = null;
  }
}
