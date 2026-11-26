const modelEditor = document.querySelector('#model-json');
const lineCount = document.querySelector('#line-count');
const announcement = document.querySelector('#editor-announcement');
const formatButton = document.querySelector('#format-json');
const exampleButton = document.querySelector('[data-load-example]');
const classDiagram = document.querySelector('#class-diagram');
const stateDiagrams = document.querySelector('#state-diagrams');
const visualizationStatus = document.querySelector('#visualization-status');
const modelSummary = document.querySelector('#model-summary');
const useCaseDiagrams = document.querySelector('#use-case-diagrams');
const activityDiagrams = document.querySelector('#activity-diagrams');
const sequenceDiagrams = document.querySelector('#sequence-diagrams');
const communicationDiagrams = document.querySelector('#communication-diagrams');
const interactionOverviewDiagrams = document.querySelector('#interaction-overview-diagrams');

function createElement(tag, className, text) {
    const element = document.createElement(tag);
    if (className) {
        element.className = className;
    }
    if (text !== undefined) {
        element.textContent = text;
    }
    return element;
}

function createSvgElement(tag, attributes = {}) {
    const element = document.createElementNS('http://www.w3.org/2000/svg', tag);
    for (const [name, value] of Object.entries(attributes)) {
        element.setAttribute(name, value);
    }
    return element;
}

function showEmpty(container, message) {
    container.replaceChildren(createElement('p', 'diagram-empty', message));
}

function renderClassDiagram(model) {
    const classes = Array.isArray(model.classes) ? model.classes : [];
    const associations = Array.isArray(model.associations) ? model.associations : [];
    const types = Array.isArray(model.types) ? model.types : [];
    classDiagram.replaceChildren();

    if (classes.length === 0) {
        showEmpty(classDiagram, 'Belum ada kelas untuk divisualisasikan.');
        return;
    }

    const enumTypes = new Map(types.filter((type) => type?.name).map((type) => [type.name, type]));
    const cards = createElement('div', 'class-cards');
    for (const definition of classes) {
        if (!definition || typeof definition.name !== 'string') {
            continue;
        }

        const card = createElement('article', 'class-card');
        const heading = createElement('div', 'class-card-heading');
        heading.append(
            createElement('span', 'class-kind', 'class'),
            createElement('strong', '', definition.name)
        );
        card.append(heading);
        if (definition.superclass) {
            card.append(createElement('p', 'class-superclass', `extends ${definition.superclass}`));
        }

        const attributes = Array.isArray(definition.attributes) ? definition.attributes : [];
        const members = createElement('ul', 'class-members');
        if (attributes.length === 0) {
            members.append(createElement('li', 'member-muted', '—'));
        }
        for (const attribute of attributes) {
            if (!attribute || typeof attribute.name !== 'string') {
                continue;
            }
            const type = typeof attribute.type === 'string' ? attribute.type : 'mixed';
            const enumType = enumTypes.get(type);
            const typeLabel = enumType ? `${type} · enum` : type;
            const visibility = ({ public: '+', protected: '#', private: '−' })[attribute.visibility] ?? '+';
            members.append(createElement('li', '', `${visibility} ${attribute.name}: ${typeLabel}${attribute.nullable ? '?' : ''}`));
        }
        card.append(members);

        const operations = Array.isArray(definition.operations) ? definition.operations : [];
        if (operations.length > 0) {
            const operationList = createElement('ul', 'class-operations');
            for (const operation of operations) {
                if (operation && typeof operation.name === 'string') {
                    operationList.append(createElement('li', '', `${operation.name}() : ${operation.returnType ?? 'void'}`));
                }
            }
            card.append(operationList);
        }
        cards.append(card);
    }
    for (const type of types) {
        if (!type || type.kind !== 'enum' || typeof type.name !== 'string') {
            continue;
        }
        const card = createElement('article', 'class-card enum-card');
        const heading = createElement('div', 'class-card-heading');
        heading.append(
            createElement('span', 'class-kind', 'enum'),
            createElement('strong', '', type.name)
        );
        card.append(heading);
        const cases = createElement('ul', 'class-members');
        for (const enumCase of Array.isArray(type.cases) ? type.cases : []) {
            if (enumCase && typeof enumCase.name === 'string') {
                const value = typeof enumCase.value === 'string' ? ` = "${enumCase.value}"` : '';
                cases.append(createElement('li', '', enumCase.name + value));
            }
        }
        card.append(cases);
        cards.append(card);
    }
    classDiagram.append(cards);

    const relationSection = createElement('div', 'relationship-list');
    relationSection.append(createElement('h4', '', 'Relasi antar class'));
    const relations = [];
    for (const definition of classes) {
        if (definition?.superclass && typeof definition.name === 'string') {
            relations.push({
                label: 'Generalisasi',
                participants: [{ class: definition.name, role: 'subclass', multiplicity: '' }, { class: definition.superclass, role: 'superclass', multiplicity: '' }],
            });
        }
    }
    for (const association of associations) {
        if (association && Array.isArray(association.participants)) {
            relations.push({ label: `${association.name ?? 'Association'} · ${association.relationshipId ?? ''}`, participants: association.participants });
        }
    }
    if (relations.length === 0) {
        relationSection.append(createElement('p', 'diagram-empty', 'Belum ada relasi antar class.'));
    } else {
        const list = createElement('ul', 'relationship-items');
        for (const relation of relations) {
            const item = createElement('li', 'relationship-item');
            item.append(createElement('span', 'relationship-name', relation.label));
            const participants = createElement('div', 'relationship-participants');
            for (const participant of relation.participants) {
                if (!participant || typeof participant.class !== 'string') {
                    continue;
                }
                const participantLabel = [participant.multiplicity, participant.role, participant.class].filter(Boolean).join(' ');
                participants.append(createElement('span', 'relationship-participant', participantLabel));
            }
            item.append(participants);
            list.append(item);
        }
        relationSection.append(list);
    }
    classDiagram.append(relationSection);
    document.querySelector('#class-diagram-summary').textContent =
        `${classes.length} class · ${associations.length} association · tipe primitive dan enum`;
}

function renderStateDiagram(machine, index, activeState = machine.initialState) {
    const states = Array.isArray(machine.states) ? machine.states.filter((state) => typeof state === 'string') : [];
    const transitions = Array.isArray(machine.transitions) ? machine.transitions : [];
    const stateNames = new Map(states.map((state) => [state.toLowerCase(), state]));
    const initialState = stateNames.get(String(machine.initialState).toLowerCase()) ?? machine.initialState;
    const currentState = stateNames.get(String(activeState).toLowerCase()) ?? initialState;
    const section = createElement('article', 'state-machine');
    const heading = createElement('div', 'state-machine-heading');
    heading.append(
        createElement('strong', '', machine.name ?? `State machine ${index + 1}`),
        createElement('span', '', `class ${machine.class ?? '—'}`)
    );
    section.append(heading);

    if (states.length === 0) {
        section.append(createElement('p', 'diagram-empty', 'Belum ada state.'));
        return section;
    }

    const width = Math.max(440, states.length * 150);
    const height = 170;
    const statePositions = new Map(states.map((state, stateIndex) => [state, { x: 68 + stateIndex * 145, y: 82 }]));
    const svg = createSvgElement('svg', {
        class: 'state-svg',
        viewBox: `0 0 ${width} ${height}`,
        width: String(width),
        height: String(height),
        role: 'img',
        'aria-label': `State diagram ${machine.name ?? ''}`,
    });
    const defs = createSvgElement('defs');
    const marker = createSvgElement('marker', {
        id: `arrow-${index}`,
        viewBox: '0 0 10 10',
        refX: '8',
        refY: '5',
        markerWidth: '9',
        markerHeight: '9',
        orient: 'auto-start-reverse',
    });
    marker.append(createSvgElement('path', { d: 'M 0 0 L 10 5 L 0 10 z', class: 'state-arrowhead' }));
    defs.append(marker);
    svg.append(defs);

    transitions.forEach((transition, transitionIndex) => {
        const fromState = stateNames.get(String(transition?.from).toLowerCase());
        const toState = stateNames.get(String(transition?.to).toLowerCase());
        const from = statePositions.get(fromState);
        const to = statePositions.get(toState);
        if (!from || !to) {
            return;
        }
        const path = createSvgElement('path', { class: 'state-transition' });
        if (fromState === toState) {
            path.setAttribute('d', `M ${from.x - 25} ${from.y - 20} C ${from.x - 50} ${from.y - 75}, ${from.x + 50} ${from.y - 75}, ${from.x + 25} ${from.y - 30}`);
        } else {
            const direction = to.x > from.x ? 1 : -1;
            const startX = from.x + direction * 48;
            const endX = to.x - direction * 58;
            const bend = transitionIndex % 2 === 0 ? -23 : 23;
            path.setAttribute('d', `M ${startX} ${from.y} Q ${(startX + endX) / 2} ${from.y + bend} ${endX} ${to.y}`);
        }
        path.setAttribute('marker-end', `url(#arrow-${index})`);
        svg.append(path);

        const label = createSvgElement('text', {
            x: fromState === toState ? from.x : (from.x + to.x) / 2,
            y: fromState === toState ? from.y - 57 : from.y + (transitionIndex % 2 === 0 ? -31 : 39),
            class: 'state-event',
            'text-anchor': 'middle',
        });
        label.textContent = typeof transition.event === 'string' ? transition.event : '';
        svg.append(label);
    });

    states.forEach((state) => {
        const point = statePositions.get(state);
        if (!point) {
            return;
        }
        if (state === initialState) {
            svg.append(createSvgElement('circle', { cx: point.x - 61, cy: point.y, r: '4', class: 'state-start' }));
            svg.append(createSvgElement('path', { d: `M ${point.x - 56} ${point.y} L ${point.x - 49} ${point.y}`, class: 'state-start-line' }));
        }
        const group = createSvgElement('g');
        group.append(createSvgElement('rect', {
            x: point.x - 48,
            y: point.y - 20,
            width: '96',
            height: '40',
            rx: '10',
            class: [
                'state-node',
                state === initialState ? 'state-node-initial' : '',
                state === currentState ? 'state-node-current' : '',
            ].filter(Boolean).join(' '),
        }));
        const text = createSvgElement('text', { x: point.x, y: point.y + 4, class: 'state-label', 'text-anchor': 'middle' });
        text.textContent = state;
        group.append(text);
        svg.append(group);
    });
    section.append(svg);

    const simulator = createElement('div', 'state-simulator');
    const status = createElement('div', 'state-simulator-status');
    status.append(
        createElement('span', 'state-simulator-label', 'CURRENT STATE'),
        createElement('strong', 'state-simulator-current', currentState)
    );
    const controls = createElement('div', 'state-simulator-controls');
    const availableEvents = [...new Set(transitions
        .filter((transition) => stateNames.get(String(transition?.from).toLowerCase()) === currentState)
        .map((transition) => transition.event)
        .filter((event) => typeof event === 'string'))];
    if (availableEvents.length === 0) {
        controls.append(createElement('span', 'state-simulator-complete', 'Tidak ada transisi lanjutan'));
    }
    for (const event of availableEvents) {
        const button = createElement('button', 'state-event-button', event);
        button.type = 'button';
        button.addEventListener('click', () => {
            const transition = transitions.find((candidate) =>
                stateNames.get(String(candidate?.from).toLowerCase()) === currentState
                && candidate.event === event
            );
            if (transition) {
                const nextState = stateNames.get(String(transition.to).toLowerCase());
                section.replaceWith(renderStateDiagram(machine, index, nextState));
            }
        });
        controls.append(button);
    }
    const resetButton = createElement('button', 'state-reset-button', 'Reset');
    resetButton.type = 'button';
    resetButton.disabled = currentState === initialState;
    resetButton.addEventListener('click', () => {
        section.replaceWith(renderStateDiagram(machine, index, initialState));
    });
    controls.append(resetButton);
    simulator.append(status, controls);
    section.append(simulator);
    return section;
}

function addArrowMarker(svg, id) {
    const defs = createSvgElement('defs');
    const marker = createSvgElement('marker', {
        id,
        viewBox: '0 0 10 10',
        refX: '8',
        refY: '5',
        markerWidth: '6',
        markerHeight: '6',
        orient: 'auto-start-reverse',
    });
    marker.append(createSvgElement('path', { d: 'M 0 0 L 10 5 L 0 10 z', class: 'diagram-arrowhead' }));
    defs.append(marker);
    svg.append(defs);
}

function appendSvgText(svg, text, x, y, className, anchor = 'middle') {
    const element = createSvgElement('text', { x, y, class: className, 'text-anchor': anchor });
    element.textContent = text;
    svg.append(element);
    return element;
}

function appendDiagramCard(container, name) {
    const card = createElement('article', 'diagram-card');
    card.append(createElement('h4', 'diagram-card-title', name));
    container.append(card);
    return card;
}

function makeDiagramSvg(card, name, width, height, className = 'diagram-svg') {
    const svg = createSvgElement('svg', {
        class: className,
        viewBox: `0 0 ${width} ${height}`,
        width: String(width),
        height: String(height),
        role: 'img',
        'aria-label': name,
    });
    card.append(svg);
    return svg;
}

function renderUseCaseDiagrams(useCases) {
    useCaseDiagrams.replaceChildren();
    if (useCases.length === 0) {
        showEmpty(useCaseDiagrams, 'Belum ada use case di model.');
        return;
    }

    const card = appendDiagramCard(useCaseDiagrams, 'Use cases and actors');
    const actors = [...new Set(useCases.map((useCase) => useCase.actor))];
    const rowHeight = 75;
    const height = Math.max(150, useCases.length * rowHeight + 35);
    const svg = makeDiagramSvg(card, 'Use Case Diagram', 560, height);
    const useCasePositions = new Map(useCases.map((useCase, index) => [useCase.name, 45 + index * rowHeight]));
    const actorPositions = new Map(actors.map((actor) => {
        const rows = useCases.filter((useCase) => useCase.actor === actor).map((useCase) => useCasePositions.get(useCase.name));
        return [actor, rows.reduce((sum, y) => sum + y, 0) / rows.length];
    }));

    useCases.forEach((useCase) => {
        const y = useCasePositions.get(useCase.name);
        const actorY = actorPositions.get(useCase.actor);
        svg.append(createSvgElement('line', {
            x1: '125',
            y1: String(actorY),
            x2: '250',
            y2: String(y),
            class: 'use-case-link',
        }));
        svg.append(createSvgElement('ellipse', {
            cx: '370',
            cy: String(y),
            rx: '112',
            ry: '27',
            class: 'use-case-oval',
        }));
        appendSvgText(svg, useCase.name, 370, y + 4, 'use-case-label');
    });

    actors.forEach((actor) => {
        const y = actorPositions.get(actor);
        const group = createSvgElement('g', { class: 'use-case-actor' });
        group.append(createSvgElement('circle', { cx: '77', cy: String(y - 22), r: '9', class: 'actor-shape' }));
        group.append(createSvgElement('line', { x1: '77', y1: String(y - 13), x2: '77', y2: String(y + 17), class: 'actor-shape' }));
        group.append(createSvgElement('line', { x1: '60', y1: String(y - 2), x2: '94', y2: String(y - 2), class: 'actor-shape' }));
        group.append(createSvgElement('line', { x1: '77', y1: String(y + 17), x2: '62', y2: String(y + 35), class: 'actor-shape' }));
        group.append(createSvgElement('line', { x1: '77', y1: String(y + 17), x2: '92', y2: String(y + 35), class: 'actor-shape' }));
        svg.append(group);
        appendSvgText(svg, actor, 77, y + 51, 'use-case-label');
    });
}

function renderSequenceDiagrams(interactions) {
    sequenceDiagrams.replaceChildren();
    if (interactions.length === 0) {
        showEmpty(sequenceDiagrams, 'Belum ada interaksi untuk sequence diagram.');
        return;
    }

    interactions.forEach((interaction) => {
        const card = appendDiagramCard(sequenceDiagrams, interaction.name);
        const participants = interaction.participants;
        const width = Math.max(440, participants.length * 155);
        const height = Math.max(180, 95 + interaction.messages.length * 52);
        const svg = makeDiagramSvg(card, `Sequence Diagram ${interaction.name}`, width, height);
        const xPositions = new Map(participants.map((participant, index) => [participant, 75 + index * 150]));
        const markerId = `sequence-arrow-${interactions.indexOf(interaction)}`;
        addArrowMarker(svg, markerId);

        participants.forEach((participant) => {
            const x = xPositions.get(participant);
            svg.append(createSvgElement('rect', {
                x: String(x - 58),
                y: '15',
                width: '116',
                height: '34',
                rx: '7',
                class: 'sequence-participant',
            }));
            appendSvgText(svg, participant, x, 36, 'diagram-node-label');
            svg.append(createSvgElement('line', {
                x1: String(x),
                y1: '49',
                x2: String(x),
                y2: String(height - 15),
                class: 'sequence-lifeline',
            }));
        });

        interaction.messages.forEach((message, index) => {
            const from = xPositions.get(message.from);
            const to = xPositions.get(message.to);
            const y = 78 + index * 52;
            if (from === undefined || to === undefined) {
                return;
            }
            if (from === to) {
                svg.append(createSvgElement('path', {
                    d: `M ${from} ${y} h 38 v 22 h -31`,
                    class: 'sequence-message',
                    'marker-end': `url(#${markerId})`,
                }));
                appendSvgText(svg, `${index + 1}. ${message.message}`, from + 24, y - 6, 'sequence-message-label');
                return;
            }
            svg.append(createSvgElement('line', {
                x1: String(from),
                y1: String(y),
                x2: String(to),
                y2: String(y),
                class: 'sequence-message',
                'marker-end': `url(#${markerId})`,
            }));
            appendSvgText(svg, `${index + 1}. ${message.message}`, (from + to) / 2, y - 7, 'sequence-message-label');
        });
    });
}

function renderCommunicationDiagrams(interactions) {
    communicationDiagrams.replaceChildren();
    if (interactions.length === 0) {
        showEmpty(communicationDiagrams, 'Belum ada interaksi untuk communication diagram.');
        return;
    }

    interactions.forEach((interaction, diagramIndex) => {
        const card = appendDiagramCard(communicationDiagrams, interaction.name);
        const participants = interaction.participants;
        const width = Math.max(450, participants.length * 150);
        const height = 330;
        const svg = makeDiagramSvg(card, `Communication Diagram ${interaction.name}`, width, height);
        const markerId = `communication-arrow-${diagramIndex}`;
        addArrowMarker(svg, markerId);
        const centerX = width / 2;
        const centerY = height / 2;
        const radiusX = Math.max(110, width * 0.34);
        const radiusY = 95;
        const positions = new Map(participants.map((participant, index) => {
            const angle = -Math.PI / 2 + (Math.PI * 2 * index) / participants.length;
            return [participant, { x: centerX + Math.cos(angle) * radiusX, y: centerY + Math.sin(angle) * radiusY }];
        }));

        interaction.messages.forEach((message, index) => {
            const from = positions.get(message.from);
            const to = positions.get(message.to);
            if (!from || !to) {
                return;
            }
            const dx = to.x - from.x;
            const dy = to.y - from.y;
            const length = Math.hypot(dx, dy) || 1;
            const offset = (index % 2 === 0 ? -1 : 1) * 11;
            const midX = (from.x + to.x) / 2 - (dy / length) * offset;
            const midY = (from.y + to.y) / 2 + (dx / length) * offset;
            svg.append(createSvgElement('line', {
                x1: String(from.x),
                y1: String(from.y),
                x2: String(to.x),
                y2: String(to.y),
                class: 'communication-link',
                'marker-end': `url(#${markerId})`,
            }));
            appendSvgText(svg, `${index + 1}. ${message.message}`, midX, midY, 'communication-message-label');
        });

        participants.forEach((participant) => {
            const point = positions.get(participant);
            svg.append(createSvgElement('rect', {
                x: String(point.x - 57),
                y: String(point.y - 20),
                width: '114',
                height: '40',
                rx: '9',
                class: 'communication-node',
            }));
            appendSvgText(svg, participant, point.x, point.y + 4, 'diagram-node-label');
        });
    });
}

function renderFlowDiagrams(container, diagrams, options) {
    container.replaceChildren();
    if (diagrams.length === 0) {
        showEmpty(container, options.emptyMessage);
        return;
    }

    diagrams.forEach((diagram, diagramIndex) => {
        const card = appendDiagramCard(container, diagram.name);
        const nodes = diagram.nodes;
        const width = Math.max(570, nodes.length * 155);
        const height = 230;
        const svg = makeDiagramSvg(card, `${options.title} ${diagram.name}`, width, height);
        const markerId = `${options.markerPrefix}-${diagramIndex}`;
        addArrowMarker(svg, markerId);
        const positions = new Map(nodes.map((node, index) => {
            const branchTarget = diagram.transitions.find((transition) => transition.to === node.name && transition.label);
            let y = 110;
            if (branchTarget) {
                y = /^(yes|true|success|approved)$/i.test(branchTarget.label) ? 62 : 165;
            }
            if (node.type === 'decision') {
                y = 110;
            }
            return [node.name, { x: 80 + index * 145, y }];
        }));

        diagram.transitions.forEach((transition, transitionIndex) => {
            const from = positions.get(transition.from);
            const to = positions.get(transition.to);
            if (!from || !to) {
                return;
            }
            const direction = to.x >= from.x ? 1 : -1;
            const bend = transitionIndex % 2 === 0 ? -20 : 20;
            svg.append(createSvgElement('path', {
                d: `M ${from.x + direction * 38} ${from.y} Q ${(from.x + to.x) / 2} ${(from.y + to.y) / 2 + bend} ${to.x - direction * 38} ${to.y}`,
                class: 'flow-transition',
                'marker-end': `url(#${markerId})`,
            }));
            if (transition.label) {
                appendSvgText(svg, transition.label, (from.x + to.x) / 2, (from.y + to.y) / 2 + bend - 5, 'flow-transition-label');
            }
        });

        nodes.forEach((node) => {
            const point = positions.get(node.name);
            const isInitial = node.name === diagram.initial || node.type === 'initial';
            const label = node.type === 'interaction' ? (node.interaction ?? node.name) : node.name;
            if (isInitial) {
                svg.append(createSvgElement('circle', { cx: String(point.x), cy: String(point.y), r: '11', class: 'flow-initial' }));
            } else if (node.type === 'decision') {
                svg.append(createSvgElement('polygon', {
                    points: `${point.x},${point.y - 32} ${point.x + 42},${point.y} ${point.x},${point.y + 32} ${point.x - 42},${point.y}`,
                    class: 'flow-decision',
                }));
                appendSvgText(svg, label, point.x, point.y + 4, 'flow-node-label');
            } else if (node.type === 'final' || node.type === 'activityFinal') {
                svg.append(createSvgElement('circle', { cx: String(point.x), cy: String(point.y), r: '13', class: 'flow-final-outer' }));
                svg.append(createSvgElement('circle', { cx: String(point.x), cy: String(point.y), r: '8', class: 'flow-final-inner' }));
            } else {
                const shapeClass = node.type === 'interaction' ? 'flow-interaction' : 'flow-action';
                svg.append(createSvgElement('rect', {
                    x: String(point.x - 58),
                    y: String(point.y - 21),
                    width: '116',
                    height: '42',
                    rx: node.type === 'interaction' ? '21' : '9',
                    class: shapeClass,
                }));
                appendSvgText(svg, label, point.x, point.y + 4, 'flow-node-label');
            }
        });
    });
}

function renderVisualizations() {
    try {
        const model = JSON.parse(modelEditor.value);
        if (!model || Array.isArray(model) || typeof model !== 'object') {
            throw new Error('Model harus berupa objek JSON.');
        }
        modelSummary.textContent = [model.domain, model.namespace].filter((value) => typeof value === 'string' && value).join(' · ');
        renderClassDiagram(model);
        const machines = Array.isArray(model.stateMachines) ? model.stateMachines : [];
        stateDiagrams.replaceChildren();
        if (machines.length === 0) {
            showEmpty(stateDiagrams, 'Belum ada state machine di model.');
        } else {
            machines.forEach((machine, index) => {
                if (machine && typeof machine === 'object') {
                    stateDiagrams.append(renderStateDiagram(machine, index));
                }
            });
        }
        document.querySelector('#state-diagram-summary').textContent = `${machines.length} state machine`;
        const diagrams = model.diagrams ?? {};
        const useCases = Array.isArray(diagrams.useCases) ? diagrams.useCases : [];
        const activities = Array.isArray(diagrams.activities) ? diagrams.activities : [];
        const interactions = Array.isArray(diagrams.interactions) ? diagrams.interactions : [];
        const overviews = Array.isArray(diagrams.interactionOverviews) ? diagrams.interactionOverviews : [];
        renderUseCaseDiagrams(useCases);
        renderFlowDiagrams(activityDiagrams, activities, {
            title: 'Activity Diagram',
            markerPrefix: 'activity-arrow',
            emptyMessage: 'Belum ada activity diagram di model.',
        });
        renderSequenceDiagrams(interactions);
        renderCommunicationDiagrams(interactions);
        renderFlowDiagrams(interactionOverviewDiagrams, overviews, {
            title: 'Interaction Overview Diagram',
            markerPrefix: 'overview-arrow',
            emptyMessage: 'Belum ada interaction overview di model.',
        });
        document.querySelector('#use-case-summary').textContent = `${useCases.length} use case`;
        document.querySelector('#activity-summary').textContent = `${activities.length} activity diagram`;
        document.querySelector('#sequence-summary').textContent = `${interactions.length} sequence diagram`;
        document.querySelector('#communication-summary').textContent = `${interactions.length} communication diagram`;
        document.querySelector('#overview-summary').textContent = `${overviews.length} interaction overview`;
        visualizationStatus.textContent = 'Diagram diperbarui dari JSON';
        visualizationStatus.classList.remove('visualization-error');
    } catch (error) {
        modelSummary.textContent = '';
        showEmpty(classDiagram, 'JSON belum valid; diagram akan tampil setelah diperbaiki.');
        showEmpty(stateDiagrams, 'JSON belum valid; diagram akan tampil setelah diperbaiki.');
        showEmpty(useCaseDiagrams, 'JSON belum valid; diagram akan tampil setelah diperbaiki.');
        showEmpty(activityDiagrams, 'JSON belum valid; diagram akan tampil setelah diperbaiki.');
        showEmpty(sequenceDiagrams, 'JSON belum valid; diagram akan tampil setelah diperbaiki.');
        showEmpty(communicationDiagrams, 'JSON belum valid; diagram akan tampil setelah diperbaiki.');
        showEmpty(interactionOverviewDiagrams, 'JSON belum valid; diagram akan tampil setelah diperbaiki.');
        document.querySelector('#class-diagram-summary').textContent = 'JSON tidak valid';
        document.querySelector('#state-diagram-summary').textContent = 'JSON tidak valid';
        document.querySelector('#use-case-summary').textContent = 'JSON tidak valid';
        document.querySelector('#activity-summary').textContent = 'JSON tidak valid';
        document.querySelector('#sequence-summary').textContent = 'JSON tidak valid';
        document.querySelector('#communication-summary').textContent = 'JSON tidak valid';
        document.querySelector('#overview-summary').textContent = 'JSON tidak valid';
        visualizationStatus.textContent = error.message;
        visualizationStatus.classList.add('visualization-error');
    }
}

function updateLineCount() {
    const lines = modelEditor.value.split(/\r\n|\r|\n/).length;
    lineCount.textContent = `${lines} baris`;
}

function announce(message) {
    announcement.textContent = message;
}

modelEditor.addEventListener('input', updateLineCount);
modelEditor.addEventListener('input', renderVisualizations);
updateLineCount();
renderVisualizations();

formatButton.addEventListener('click', () => {
    try {
        modelEditor.value = JSON.stringify(JSON.parse(modelEditor.value), null, 2);
        updateLineCount();
        renderVisualizations();
        announce('JSON berhasil dirapikan.');
    } catch (error) {
        announce(`JSON belum valid: ${error.message}`);
    }
});

exampleButton.addEventListener('click', () => {
    modelEditor.value = exampleButton.dataset.example;
    updateLineCount();
    renderVisualizations();
    announce('Contoh model dimuat.');
    modelEditor.focus();
});

const outputSelect = document.querySelector('#output-select');
if (outputSelect) {
    const panels = [...document.querySelectorAll('[data-output-panel]')];
    const activePanel = () => panels.find((panel) => panel.dataset.filename === outputSelect.value);

    function showSelectedOutput() {
        for (const panel of panels) {
            panel.hidden = panel !== activePanel();
        }
    }

    outputSelect.addEventListener('change', showSelectedOutput);
    showSelectedOutput();

    function copyWithSelection(code) {
        const temporaryInput = document.createElement('textarea');
        temporaryInput.value = code;
        temporaryInput.setAttribute('readonly', '');
        temporaryInput.setAttribute('aria-hidden', 'true');
        temporaryInput.style.position = 'fixed';
        temporaryInput.style.left = '-10000px';
        document.body.append(temporaryInput);
        temporaryInput.select();

        try {
            return document.execCommand('copy');
        } finally {
            temporaryInput.remove();
        }
    }

    document.querySelector('#copy-output').addEventListener('click', async (event) => {
        const button = event.currentTarget;
        const code = activePanel()?.querySelector('code')?.textContent;
        if (code === undefined) {
            return;
        }

        try {
            await navigator.clipboard.writeText(code);
        } catch {
            if (!copyWithSelection(code)) {
                document.querySelector('#copy-feedback').textContent = 'Salin manual dari pratinjau ·';
                return;
            }
        }

        document.querySelector('#copy-feedback').textContent = 'Tersalin ·';
        button.querySelector('span').textContent = 'Tersalin';
    });

    document.querySelector('#download-output').addEventListener('click', () => {
        const panel = activePanel();
        const code = panel?.querySelector('code')?.textContent;
        if (code === undefined) {
            return;
        }

        const filename = panel.dataset.filename.split('/').pop();
        const downloadUrl = URL.createObjectURL(new Blob([code], { type: 'text/php;charset=utf-8' }));
        const link = document.createElement('a');
        link.href = downloadUrl;
        link.download = filename;
        link.click();
        setTimeout(() => URL.revokeObjectURL(downloadUrl), 1000);
    });
}
