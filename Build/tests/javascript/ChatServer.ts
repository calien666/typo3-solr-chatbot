import { createServer, IncomingMessage, Server, ServerResponse } from 'node:http';
import type { AddressInfo } from 'node:net';

/**
 * A real HTTP server standing in for the chat endpoint: every test sets the reply it sends and reads the requests
 * it received.
 */
export type Reply = (response: ServerResponse) => Promise<void> | void;

export interface ReceivedRequest {
  method: string;
  contentType: string;
  body: unknown;
}

export class ChatServer {
  readonly requests: ReceivedRequest[] = [];
  private reply: Reply = (response) => {
    response.writeHead(500).end();
  };
  private readonly server: Server = createServer((request, response) => {
    void this.handle(request, response);
  });

  async start(): Promise<string> {
    await new Promise<void>((resolve) => this.server.listen(0, '127.0.0.1', resolve));
    return `http://127.0.0.1:${(this.server.address() as AddressInfo).port}/_chatbot/ask`;
  }

  async stop(): Promise<void> {
    this.server.closeAllConnections();
    await new Promise<void>((resolve) => this.server.close(() => resolve()));
  }

  replyWith(reply: Reply): void {
    this.reply = reply;
  }

  /**
   * Streams the given pieces of the body one after another, with a short pause in between, so each arrives in a
   * network chunk of its own.
   */
  static stream(pieces: (string | Uint8Array)[], status = 200): Reply {
    return async (response) => {
      response.writeHead(status, { 'Content-Type': 'application/x-ndjson' });
      response.flushHeaders();
      for (const piece of pieces) {
        response.write(piece);
        await new Promise((resolve) => setTimeout(resolve, 20));
      }
      response.end();
    };
  }

  static lines(events: object[]): string[] {
    return events.map((event) => JSON.stringify(event) + '\n');
  }

  static json(status: number, body: object, headers: Record<string, string> = {}): Reply {
    return (response) => {
      response.writeHead(status, { 'Content-Type': 'application/json', ...headers }).end(JSON.stringify(body));
    };
  }

  private async handle(request: IncomingMessage, response: ServerResponse): Promise<void> {
    let body = '';
    for await (const chunk of request) {
      body += chunk;
    }
    this.requests.push({
      method: request.method ?? '',
      contentType: request.headers['content-type'] ?? '',
      body: body === '' ? null : JSON.parse(body),
    });
    await this.reply(response);
  }
}
