/** Where AI and voice are processed, from the services set up on the server (Sprint 50.13). */
export interface ProcessingService {
    name: string;
    where: string;
    overseas: boolean;
}

export interface WhereProcessed {
    ai: ProcessingService | null;
    voice: ProcessingService[];
    countries: string[];
}

/** "OpenAI, in the United States, or Amazon Transcribe, in Australia (Sydney)". */
export function describeServices(services: ProcessingService[]): string {
    return services.map((s) => `${s.name}, ${s.where}`).join(', or ');
}
