import { readFileSync } from 'node:fs';
import { Logger } from '@nestjs/common';
import mysql, { type Pool, type PoolOptions, type ResultSetHeader, type RowDataPacket } from 'mysql2/promise';
import type { ReminderKind } from '../messaging/contracts.js';
import type { NewNotification, NotificationRecord, NotificationStore } from './notification-store.js';

export interface MySqlOptions {
  host: string;
  port: number;
  user: string;
  password: string;
  database: string;
  /** Path to a CA bundle. When set, TLS is required (Azure Database for MySQL). */
  sslCaPath?: string;
  /** Create the database when it is missing. */
  createDatabase: boolean;
  /**
   * Let mysql2 fetch the server's RSA key for caching_sha2_password over plain TCP.
   * Only for a private network such as docker compose; in Azure use TLS (sslCaPath) instead.
   */
  allowPublicKeyRetrieval?: boolean;
}

interface NotificationRow extends RowDataPacket {
  id: string;
  user_id: number;
  reminder_key: string;
  kind: ReminderKind;
  ref_id: number;
  title: string;
  at: Date;
  delivered: number;
  correlation_id: string | null;
  created_at: Date;
}

const SCHEMA = `
CREATE TABLE IF NOT EXISTS notifications (
  id             CHAR(36)        NOT NULL PRIMARY KEY,
  user_id        BIGINT UNSIGNED NOT NULL,
  reminder_key   VARCHAR(191)    NOT NULL,
  kind           VARCHAR(16)     NOT NULL,
  ref_id         BIGINT UNSIGNED NOT NULL,
  title          VARCHAR(255)    NOT NULL,
  at             DATETIME        NOT NULL,
  delivered      TINYINT(1)      NOT NULL DEFAULT 0,
  correlation_id VARCHAR(128)    NULL,
  created_at     DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY notifications_user_reminder_unique (user_id, reminder_key),
  KEY notifications_user_created_index (user_id, created_at),
  KEY notifications_created_index (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`;

/** MySQL adapter. All timestamps are stored in UTC. */
export class MySqlNotificationStore implements NotificationStore {
  private readonly logger = new Logger(MySqlNotificationStore.name);

  private constructor(private readonly pool: Pool) {}

  static async connect(options: MySqlOptions): Promise<MySqlNotificationStore> {
    const base: PoolOptions = {
      host: options.host,
      port: options.port,
      user: options.user,
      password: options.password,
      timezone: 'Z',
      connectionLimit: 10,
      ssl: options.sslCaPath ? { ca: readFileSync(options.sslCaPath, 'utf8'), rejectUnauthorized: true } : undefined,
      allowPublicKeyRetrieval: !options.sslCaPath && options.allowPublicKeyRetrieval === true,
    };

    if (options.createDatabase) {
      const admin = await mysql.createConnection(base);
      await admin.query(`CREATE DATABASE IF NOT EXISTS \`${options.database.replace(/`/g, '')}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`);
      await admin.end();
    }

    const pool = mysql.createPool({ ...base, database: options.database });
    await pool.query(SCHEMA);

    const store = new MySqlNotificationStore(pool);
    store.logger.log(`Connected to MySQL ${options.host}/${options.database}`);

    return store;
  }

  async insert(notification: NewNotification): Promise<NotificationRecord | null> {
    const createdAt = new Date();
    const [result] = await this.pool.execute<ResultSetHeader>(
      `INSERT IGNORE INTO notifications
         (id, user_id, reminder_key, kind, ref_id, title, at, delivered, correlation_id, created_at)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
      [
        notification.id,
        notification.userId,
        notification.reminderKey,
        notification.kind,
        notification.refId,
        notification.title.slice(0, 255),
        notification.at,
        notification.delivered ? 1 : 0,
        notification.correlationId,
        createdAt,
      ],
    );

    return result.affectedRows === 0 ? null : { ...notification, createdAt };
  }

  async forUser(userId: number, limit: number): Promise<NotificationRecord[]> {
    // LIMIT cannot be a bound parameter with execute(), so it is a clamped integer.
    const safeLimit = Math.max(1, Math.min(100, Math.trunc(limit)));
    const [rows] = await this.pool.execute<NotificationRow[]>(
      `SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, at DESC LIMIT ${safeLimit}`,
      [userId],
    );

    return rows.map((row) => this.hydrate(row));
  }

  async setDelivered(id: string, delivered: boolean): Promise<void> {
    await this.pool.execute('UPDATE notifications SET delivered = ? WHERE id = ?', [delivered ? 1 : 0, id]);
  }

  async prune(before: Date): Promise<number> {
    const [result] = await this.pool.execute<ResultSetHeader>('DELETE FROM notifications WHERE created_at < ?', [before]);

    return result.affectedRows;
  }

  async ping(): Promise<void> {
    await this.pool.query('SELECT 1');
  }

  async close(): Promise<void> {
    await this.pool.end();
  }

  private hydrate(row: NotificationRow): NotificationRecord {
    return {
      id: row.id,
      userId: Number(row.user_id),
      reminderKey: row.reminder_key,
      kind: row.kind,
      refId: Number(row.ref_id),
      title: row.title,
      at: row.at,
      delivered: row.delivered === 1,
      correlationId: row.correlation_id,
      createdAt: row.created_at,
    };
  }
}
