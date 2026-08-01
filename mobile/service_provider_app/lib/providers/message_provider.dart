import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/conversation.dart';
import '../models/message.dart';
import '../services/message_service.dart';

enum MessageStatus { initial, loading, loaded, error }

class MessageState {
  final MessageStatus status;
  final List<Conversation> conversations;
  final List<Message> messages;
  final String? error;
  final bool sending;

  MessageState({
    this.status = MessageStatus.initial,
    this.conversations = const [],
    this.messages = const [],
    this.error,
    this.sending = false,
  });

  MessageState copyWith({
    MessageStatus? status,
    List<Conversation>? conversations,
    List<Message>? messages,
    String? error,
    bool? sending,
  }) {
    return MessageState(
      status: status ?? this.status,
      conversations: conversations ?? this.conversations,
      messages: messages ?? this.messages,
      error: error,
      sending: sending ?? this.sending,
    );
  }
}

class MessageNotifier extends StateNotifier<MessageState> {
  final MessageService _service;

  MessageNotifier(this._service) : super(MessageState());

  Future<void> fetchConversations() async {
    state = state.copyWith(status: MessageStatus.loading, error: null);
    try {
      final conversations = await _service.getConversations();
      state = state.copyWith(
        status: MessageStatus.loaded,
        conversations: conversations,
      );
    } catch (e) {
      state = state.copyWith(
        status: MessageStatus.error,
        error: e.toString(),
      );
    }
  }

  Future<void> fetchMessages(int conversationId) async {
    state = state.copyWith(status: MessageStatus.loading, error: null);
    try {
      final messages = await _service.getMessages(conversationId);
      state = state.copyWith(
        status: MessageStatus.loaded,
        messages: messages,
      );
    } catch (e) {
      state = state.copyWith(
        status: MessageStatus.error,
        error: e.toString(),
      );
    }
  }

  Future<void> sendMessage({
    required int receiverId,
    required String content,
    int? propertyId,
  }) async {
    state = state.copyWith(sending: true, error: null);
    try {
      final message = await _service.sendMessage(
        receiverId: receiverId,
        content: content,
        propertyId: propertyId,
      );
      state = state.copyWith(
        messages: [...state.messages, message],
        sending: false,
      );
    } catch (e) {
      state = state.copyWith(sending: false, error: e.toString());
    }
  }

  void clearError() {
    state = state.copyWith(error: null);
  }
}

final messageProvider =
    StateNotifierProvider<MessageNotifier, MessageState>((ref) {
  return MessageNotifier(ref.read(messageServiceProvider));
});
