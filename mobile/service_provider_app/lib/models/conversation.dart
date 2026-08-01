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
    return Conversation(
      id: json['id'] ?? 0,
      participantId: json['participant_id'] ?? 0,
      participantName: json['participant_name'] ?? 'User',
      participantImage: json['participant_image'],
      lastMessage: json['last_message'] ?? '',
      lastMessageTime: json['last_message_time'] != null
          ? DateTime.parse(json['last_message_time'])
          : DateTime.now(),
      unreadCount: json['unread_count'] ?? 0,
      propertyId: json['property_id'],
      propertyTitle: json['property_title'],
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
