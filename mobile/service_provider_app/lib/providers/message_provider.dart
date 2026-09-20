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
  bool _conversationsInFlight = false;
  bool _messagesInFlight = false;

  MessageNotifier(this._service) : super(MessageState());

  static bool _sameConversations(List<Conversation> a, List<Conversation> b) {
    if (a.length != b.length) return false;
    for (var i = 0; i < a.length; i++) {
      if (a[i].id != b[i].id ||
          a[i].unreadCount != b[i].unreadCount ||
          a[i].lastMessage != b[i].lastMessage ||
          a[i].lastMessageTime != b[i].lastMessageTime) {
        return false;
      }
    }
    return true;
  }

  static bool _sameMessages(List<Message> a, List<Message> b) {
    if (a.length != b.length) return false;
    if (a.isEmpty) return true;
    final x = a.last, y = b.last;
    return x.id == y.id && x.content == y.content && x.senderId == y.senderId;
  }

  Future<void> fetchConversations({bool silent = false}) async {
    if (_conversationsInFlight) return;
    _conversationsInFlight = true;
    state = state.copyWith(
      status: silent ? state.status : MessageStatus.loading,
      error: silent ? state.error : null,
    );
    try {
      final conversations = await _service.getConversations();
      if (!silent || !_sameConversations(state.conversations, conversations)) {
        state = state.copyWith(
          status: MessageStatus.loaded,
          conversations: conversations,
        );
      }
    } catch (e) {
      if (!silent) {
        state = state.copyWith(
          status: MessageStatus.error,
          error: e.toString(),
        );
      }
    } finally {
      _conversationsInFlight = false;
    }
  }

  Future<void> fetchMessages(int conversationId, {bool silent = false}) async {
    if (_messagesInFlight) return;
    _messagesInFlight = true;
    state = state.copyWith(
      status: silent ? state.status : MessageStatus.loading,
      error: silent ? state.error : null,
    );
    try {
      final messages = await _service.getMessages(conversationId);
      if (!silent || !_sameMessages(state.messages, messages)) {
        state = state.copyWith(
          status: MessageStatus.loaded,
          messages: messages,
        );
      }
    } catch (e) {
      if (!silent) {
        state = state.copyWith(
          status: MessageStatus.error,
          error: e.toString(),
        );
      }
    } finally {
      _messagesInFlight = false;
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
