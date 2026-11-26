# Wykresix - Entity Relationship Diagram

```mermaid
erDiagram
    USER ||--o{ WORKOUT : owns
    USER |o--o{ EXERCISE : owns
    USER ||--o{ MEASUREMENT : records
    USER ||--o{ CATEGORY : owns
    WORKOUT ||--o{ WORKOUT_EXERCISE : contains
    EXERCISE ||--o{ WORKOUT_EXERCISE : references
    WORKOUT_EXERCISE ||--o{ EXERCISE_SET : contains
    CATEGORY ||--o{ OBSERVATION : contains
    CATEGORY ||--o{ GOAL : defines

    USER {
        int id PK
        string email UK
        json roles
        string password
    }

    WORKOUT {
        int id PK
        string name
        date date
        int user_id FK
    }

    EXERCISE {
        int id PK
        string name
        string muscle_group
        int user_id FK
    }

    WORKOUT_EXERCISE {
        int id PK
        int workout_id FK
        int exercise_id FK
    }

    EXERCISE_SET {
        int id PK
        int repetitions
        float weight
        int set_number
        int workout_exercise_id FK
    }

    MEASUREMENT {
        int id PK
        date date
        float weight
        float arm
        float chest
        float waist
        float thigh
        int user_id FK
    }

    CATEGORY {
        int id PK
        string name
        int user_id FK
    }

    OBSERVATION {
        int id PK
        date date
        float value
        int category_id FK
    }

    GOAL {
        int id PK
        float target_value
        date deadline
        boolean achieved
        int category_id FK
    }
```
