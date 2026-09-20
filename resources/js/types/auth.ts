export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Student = {
    id: number;
    name: string;
    matric_number: string;
    /** the student's account (the Student panel) */
    home_url: string;
};

export type Auth = {
    user: User;
    student: Student | null;
};
