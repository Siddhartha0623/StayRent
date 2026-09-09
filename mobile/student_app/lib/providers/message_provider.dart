import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/conversation.dart';
import '../models/message.dart';
import '../services/message_service.dart';

class MessageState {
  final List<Conversation> conversations;
  final List<Message> currentMessages;
  final bool isLoadingConversations;
  final bool isLoadingMessages;
  final bool isSending;
  final String? error;
  final String? currentConversationId;

  MessageState({
    this.conversations = const [],
    this.currentMessages = const [],
    this.isLoadingConversations = false,
    this.isLoadingMessages = false,
    this.isSending = false,
    this.error,
    this.currentConversationId,
  });

  MessageState copyWith({
    List<Conversation>? conversations,
    List<Message>? currentMessages,
    bool? isLoadingConversations,
    bool? isLoadingMessages,
    bool? isSending,
    String? error,
    String? currentConversationId,
    bool clearError = false,
  }) {
    return MessageState(
      conversations: conversations ?? this.conversations,
      currentMessages: currentMessages ?? this.currentMessages,
      isLoadingConversations: isLoadingConversations ?? this.isLoadingConversations,
      isLoadingMessages: isLoadingMessages ?? this.isLoadingMessages,
      isSending: isSending ?? this.isSending,
      error: clearError ? null : (error ?? this.error),
      currentConversationId: currentConversationId ?? this.currentConversationId,
    );
  }
}

class MessageNotifier extends StateNotifier<MessageState> {
  final MessageService _service = MessageService();

  MessageNotifier() : super(MessageState()) {
    fetchConversations();
  }

  Future<void> fetchConversations() async {
    state = state.copyWith(isLoadingConversations: true, clearError: true);
    try {
      final conversations = await _service.getConversations();
      state = state.copyWith(
        conversations: conversations,
        isLoadingConversations: false,
      );
    } catch (e) {
      state = state.copyWith(
        isLoadingConversations: false,
        error: e.toString(),
      );
    }
  }

  Future<void> fetchMessages(String conversationId) async {
    state = state.copyWith(
      isLoadingMessages: true,
      currentConversationId: conversationId,
      clearError: true,
    );
    try {
      final messages = await _service.getMessages(conversationId);
      state = state.copyWith(
        currentMessages: messages,
        isLoadingMessages: false,
      );
    } catch (e) {
      state = state.copyWith(
        isLoadingMessages: false,
        error: e.toString(),
      );
    }
  }

  Future<String?> startConversation({
    required String receiverId,
    String? propertyId,
  }) async {
    try {
      final conversationId = await _service.createConversation(
        receiverId: receiverId,
        propertyId: propertyId,
      );
      await fetchConversations();
      return conversationId;
    } catch (e) {
      state = state.copyWith(error: e.toString());
      return null;
    }
  }

  Future<void> sendMessage({
    required String receiverId,
    String? propertyId,
    required String message,
  }) async {
    state = state.copyWith(isSending: true, clearError: true);
    try {
      final sent = await _service.sendMessage(
        receiverId: receiverId,
        propertyId: propertyId,
        message: message,
      );
      state = state.copyWith(
        currentMessages: [...state.currentMessages, sent],
        isSending: false,
      );
    } catch (e) {
      state = state.copyWith(
        isSending: false,
        error: e.toString(),
      );
    }
  }

  void clearMessages() {
    state = state.copyWith(
      currentMessages: [],
      currentConversationId: null,
    );
  }
}

final messageProvider = StateNotifierProvider<MessageNotifier, MessageState>((ref) {
  return MessageNotifier();
});
