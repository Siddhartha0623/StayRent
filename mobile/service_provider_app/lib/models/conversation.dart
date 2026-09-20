class Conversation {
  final int id;
  final int participantId;
  final String participantName;
  final String? participantImage;
  final String lastMessage;
  final DateTime lastMessageTime;
  final int unreadCount;
  final int? propertyId;
  final String? propertyTitle;

  Conversation({
    required this.id,
    required this.participantId,
    required this.participantName,
    this.participantImage,
    required this.lastMessage,
    required this.lastMessageTime,
    this.unreadCount = 0,
    this.propertyId,
    this.propertyTitle,
  });

  factory Conversation.fromJson(Map<String, dynamic> json) {
    final otherId = json['other_user_id'] ?? json['receiver_id'] ?? json['sender_id'] ?? 0;
    return Conversation(
      id: json['id'] ?? 0,
      participantId: json['participant_id'] ?? (otherId is int ? otherId : 0),
      participantName: json['participant_name'] ?? json['other_user_name'] ?? 'User',
      participantImage: json['participant_image'] ?? json['other_user_photo'],
      lastMessage: json['last_message'] ?? '',
      lastMessageTime: json['last_message_time'] != null
          ? (DateTime.tryParse(json['last_message_time']) ?? DateTime.now())
          : json['last_message_at'] != null
              ? (DateTime.tryParse(json['last_message_at']) ?? DateTime.now())
              : DateTime.now(),
      unreadCount: json['unread_count'] ?? 0,
      propertyId: json['property_id'],
      propertyTitle: json['property_title'] != null
          ? json['property_title']
          : json['property'] is Map<String, dynamic>
              ? (json['property'] as Map<String, dynamic>)['title']
              : null,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'participant_id': participantId,
      'participant_name': participantName,
      'participant_image': participantImage,
      'last_message': lastMessage,
      'last_message_time': lastMessageTime.toIso8601String(),
      'unread_count': unreadCount,
      'property_id': propertyId,
      'property_title': propertyTitle,
    };
  }
}
