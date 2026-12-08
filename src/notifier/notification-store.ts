import type { ReminderKind } from '../messaging/contracts.js';

export interface NewNotification {
  id: string;
  userId: number;
  reminderKey: string;
  kind: ReminderKind;
  refId: number;
  title: string;
  at: Date;
  delivered: boolean;
  correlationId: string | null;
}

export interface NotificationRecord extends NewNotification {
  createdAt: Date;
}

/** Persistence port for the notifier. It owns its own database (database-per-service). */
export interface NotificationStore {
  /** Inserts the notification. Returns null when (user, reminder key) already exists: this makes redelivery idempotent. */
  insert(notification: NewNotification): Promise<NotificationRecord | null>;
  /** The user's notifications, newest first. */
  forUser(userId: number, limit: number): Promise<NotificationRecord[]>;
  setDelivered(id: string, delivered: boolean): Promise<void>;
  /** Deletes notifications created before `before`. Returns how many were removed. */
  prune(before: Date): Promise<number>;
  ping(): Promise<void>;
  close(): Promise<void>;
}

/**
 * JSON shape served by GET /notifications. Core reads it in App\DataTransferObjects\Notification::fromArray,
 * so keep the two in step.
 */
export function presentNotification(notification: NotificationRecord) {
  return {
    id: notification.id,
    kind: notification.kind,
    ref_id: notification.refId,
    title: notification.title,
    at: notification.at.toISOString(),
    created_at: notification.createdAt.toISOString(),
  };
}
