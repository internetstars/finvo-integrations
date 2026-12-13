declare module 'n8n-workflow' {
  export type GenericValue =
    | string
    | object
    | number
    | boolean
    | undefined
    | null;

  export interface IDataObject {
    [key: string]: any;
  }

  export type JsonValue =
    | string
    | number
    | boolean
    | null
    | JsonObject
    | JsonValue[];

  export interface JsonObject {
    [key: string]: JsonValue | undefined;
  }

  export type IHttpRequestMethods =
    | 'DELETE'
    | 'GET'
    | 'HEAD'
    | 'OPTIONS'
    | 'PATCH'
    | 'POST'
    | 'PUT';

  export interface IHttpRequestOptions {
    url: string;
    baseURL?: string;
    headers?: IDataObject;
    method?: IHttpRequestMethods;
    body?: any;
    qs?: IDataObject;
    arrayFormat?: 'indices' | 'brackets' | 'repeat' | 'comma';
    auth?: {
      username: string;
      password: string;
      sendImmediately?: boolean;
    };
    disableFollowRedirect?: boolean;
    encoding?: 'arraybuffer' | 'blob' | 'document' | 'json' | 'text' | 'stream';
    skipSslCertificateValidation?: boolean;
    returnFullResponse?: boolean;
    ignoreHttpStatusErrors?: boolean;
    proxy?: {
      protocol?: string;
      host: string;
      port: number;
      auth?: {
        username: string;
        password: string;
      };
    };
    timeout?: number;
    json?: boolean;
    [key: string]: any;
  }

  export interface IRequestOptions extends IDataObject {
    uri?: string;
    url?: string;
    baseURL?: string;
    method?: IHttpRequestMethods;
    body?: any;
    qs?: IDataObject;
    headers?: IDataObject;
    json?: boolean;
    encoding?: string | null;
    resolveWithFullResponse?: boolean;
    simple?: boolean;
    formData?: IDataObject;
  }

  export const enum NodeConnectionType {
    Main = 'main',
    AiAgent = 'ai_agent',
    AiChain = 'ai_chain',
    AiDocument = 'ai_document',
    AiEmbedding = 'ai_embedding',
    AiLanguageModel = 'ai_languageModel',
    AiMemory = 'ai_memory',
    AiOutputParser = 'ai_outputParser',
    AiRetriever = 'ai_retriever',
    AiTextSplitter = 'ai_textSplitter',
    AiTool = 'ai_tool',
    AiVectorStore = 'ai_vectorStore',
  }

  export const NodeConnectionTypes: {
    readonly Main: NodeConnectionType.Main;
    readonly [key: string]: NodeConnectionType | string;
  };

  export type NodeParameterValue =
    | string
    | number
    | boolean
    | undefined
    | null;

  export type NodeParameterValueType =
    | NodeParameterValue
    | IDataObject
    | NodeParameterValue[]
    | IDataObject[];

  export type NodePropertyTypes =
    | 'boolean'
    | 'button'
    | 'collection'
    | 'color'
    | 'credentials'
    | ' credentialsSelect'
    | 'curlImport'
    | 'dateTime'
    | 'filter'
    | 'fixedCollection'
    | 'hidden'
    | 'json'
    | 'MultiOptions'
    | 'multiOptions'
    | 'notice'
    | 'number'
    | 'options'
    | 'resourceLocator'
    | 'resourceMapper'
    | ' string'
    | 'string'
    | 'workflowSelector';

  export interface IDisplayOptions {
    hide?: {
      [key: string]: Array<NodeParameterValue | any> | undefined;
    };
    show?: {
      [key: string]: Array<NodeParameterValue | any> | undefined;
    };
  }

  export interface INodePropertyOptions {
    name: string;
    value: string | number | boolean;
    action?: string;
    description?: string;
    routing?: IDataObject;
    [key: string]: any;
  }

  export interface INodePropertyCollection {
    displayName: string;
    name: string;
    values: INodeProperties[];
  }

  export interface INodePropertyTypeOptions {
    alwaysOpenEditWindow?: boolean;
    codeAutocomplete?: string;
    editor?: string;
    editorLanguage?: string;
    loadOptionsDependsOn?: string[];
    loadOptionsMethod?: string;
    maxValue?: number;
    minValue?: number;
    multipleValues?: boolean;
    multipleValueButtonText?: string;
    numberPrecision?: number;
    numberStepSize?: number;
    password?: boolean;
    rows?: number;
    showAlpha?: boolean;
    sortable?: boolean;
    expirable?: boolean;
    [key: string]: any;
  }

  export interface INodeProperties {
    displayName: string;
    name: string;
    type: NodePropertyTypes;
    typeOptions?: INodePropertyTypeOptions;
    default: NodeParameterValueType;
    description?: string;
    hint?: string;
    displayOptions?: IDisplayOptions;
    options?: Array<INodePropertyOptions | INodeProperties | INodePropertyCollection>;
    placeholder?: string;
    isNodeSetting?: boolean;
    noDataExpression?: boolean;
    required?: boolean;
    routing?: IDataObject;
    extractValue?: IDataObject;
    modes?: any[];
    [key: string]: any;
  }

  export interface IAuthenticateGeneric {
    type: 'generic';
    properties: {
      headers?: IDataObject;
      qs?: IDataObject;
      body?: IDataObject;
      auth?: IDataObject;
    };
  }

  export interface ICredentialTestRequest {
    request: IHttpRequestOptions | {
      baseURL?: string;
      url: string;
      method?: IHttpRequestMethods;
      headers?: IDataObject;
      qs?: IDataObject;
      body?: any;
      [key: string]: any;
    };
    rules?: any[];
  }

  export interface ICredentialType {
    name: string;
    displayName: string;
    documentationUrl?: string;
    properties: INodeProperties[];
    authenticate?: IAuthenticateGeneric;
    test?: ICredentialTestRequest;
    extends?: string[];
    icon?: string | { light: string; dark: string };
    genericAuth?: boolean;
  }

  export interface ICredentialDataDecryptedObject extends IDataObject {}

  export interface INodeCredentialDescription {
    name: string;
    required?: boolean;
    displayOptions?: IDisplayOptions;
    testedBy?: string | IDataObject;
  }

  export interface IWebhookDescription {
    name: string;
    httpMethod: IHttpRequestMethods | string;
    isFullPath?: boolean;
    responseCode?: string;
    responseData?: string;
    responseMode?: string;
    path: string;
    responseBinaryPropertyName?: string;
    responseContentType?: string;
    responsePropertyName?: string;
    responseHeaders?: IDataObject;
    restartWebhook?: boolean;
    ndvHideUrl?: boolean;
    ndvHideMethod?: boolean;
  }

  export interface INodeInputConfiguration {
    type: NodeConnectionType | string;
    displayName?: string;
    required?: boolean;
    maxConnections?: number;
  }

  export interface INodeOutputConfiguration {
    type: NodeConnectionType | string;
    displayName?: string;
  }

  export interface INodeTypeDescription {
    displayName: string;
    name: string;
    icon?: string | { light: string; dark: string };
    iconColor?: string;
    group: string[];
    version: number | number[];
    defaultVersion?: number;
    description: string;
    subtitle?: string;
    defaults: {
      name: string;
      color?: string;
      [key: string]: any;
    };
    inputs: Array<NodeConnectionType | string | INodeInputConfiguration>;
    outputs: Array<NodeConnectionType | string | INodeOutputConfiguration>;
    outputNames?: string[];
    properties: INodeProperties[];
    credentials?: INodeCredentialDescription[];
    webhooks?: IWebhookDescription[];
    polling?: boolean;
    usableAsTool?: boolean;
    codex?: IDataObject;
    requestDefaults?: IDataObject;
    [key: string]: any;
  }

  export interface IBinaryData {
    data: string;
    mimeType: string;
    fileType?: string;
    fileName?: string;
    directory?: string;
    fileExtension?: string;
    fileSize?: string;
    id?: string;
  }

  export interface IBinaryKeyData {
    [key: string]: IBinaryData;
  }

  export interface IPairedItemData {
    item: number;
    input?: number;
    sourceOverwrite?: IDataObject;
  }

  export interface INodeExecutionData {
    json: IDataObject;
    binary?: IBinaryKeyData;
    error?: NodeApiError | NodeOperationError | Error;
    pairedItem?: IPairedItemData | IPairedItemData[] | number;
    metadata?: IDataObject;
    [key: string]: any;
  }

  export interface INode {
    id: string;
    name: string;
    typeVersion: number;
    type: string;
    position: [number, number];
    disabled?: boolean;
    notes?: string;
    notesInFlow?: boolean;
    retryOnFail?: boolean;
    maxTries?: number;
    waitBetweenTries?: number;
    alwaysOutputData?: boolean;
    executeOnce?: boolean;
    onError?: 'stopWorkflow' | 'continueRegularOutput' | 'continueErrorOutput';
    continueOnFail?: boolean;
    parameters: IDataObject;
    credentials?: IDataObject;
    webhookId?: string;
  }

  export interface IRequestHelperFunctions {
    httpRequest(requestOptions: IHttpRequestOptions | IDataObject): Promise<any>;
    httpRequestWithAuthentication(
      this: any,
      credentialsType: string,
      requestOptions: IHttpRequestOptions | IDataObject,
      additionalCredentialOptions?: IDataObject,
    ): Promise<any>;
    request(uriOrObject: string | IRequestOptions | IDataObject, options?: IDataObject): Promise<any>;
    requestWithAuthentication(
      this: any,
      credentialsType: string,
      requestOptions: IRequestOptions | IDataObject,
      additionalCredentialOptions?: IDataObject,
      itemIndex?: number,
    ): Promise<any>;
    returnJsonArray(jsonData: IDataObject | IDataObject[]): INodeExecutionData[];
    constructExecutionMetaData(
      inputData: INodeExecutionData[],
      options: { itemData: IPairedItemData | IPairedItemData[] },
    ): INodeExecutionData[];
    prepareBinaryData(
      binaryData: Buffer,
      filePath?: string,
      mimeType?: string,
    ): Promise<IBinaryData>;
    getBinaryDataBuffer(itemIndex: number, propertyName: string): Promise<Buffer>;
    assertBinaryData(itemIndex: number, propertyName: string): IBinaryData;
    [key: string]: any;
  }

  export interface IExecuteFunctions {
    getInputData(inputIndex?: number, inputName?: string): INodeExecutionData[];
    getNodeParameter(
      parameterName: string,
      itemIndex: number,
      fallbackValue?: any,
      options?: IDataObject,
    ): any;
    getCredentials<T extends object = ICredentialDataDecryptedObject>(
      type: string,
      itemIndex?: number,
    ): Promise<T>;
    getNode(): INode;
    continueOnFail(): boolean;
    getWorkflowStaticData(type: 'global' | 'node'): IDataObject;
    evaluateExpression(expression: string, itemIndex: number): any;
    helpers: IRequestHelperFunctions;
    logger?: {
      debug(message: string, meta?: IDataObject): void;
      info(message: string, meta?: IDataObject): void;
      warn(message: string, meta?: IDataObject): void;
      error(message: string, meta?: IDataObject): void;
    };
    [key: string]: any;
  }

  export interface ILoadOptionsFunctions {
    getNodeParameter(parameterName: string, fallbackValue?: any): any;
    getCurrentNodeParameter(parameterName: string): any;
    getCurrentNodeParameters(): IDataObject | undefined;
    getCredentials<T extends object = ICredentialDataDecryptedObject>(
      type: string,
      itemIndex?: number,
    ): Promise<T>;
    getNode(): INode;
    helpers: IRequestHelperFunctions;
    [key: string]: any;
  }

  export interface IHookFunctions {
    getNodeWebhookUrl(name: string): string | undefined;
    getNodeParameter(parameterName: string, fallbackValue?: any): any;
    getWorkflowStaticData(type: 'global' | 'node'): IDataObject;
    getCredentials<T extends object = ICredentialDataDecryptedObject>(
      type: string,
      itemIndex?: number,
    ): Promise<T>;
    getNode(): INode;
    getWebhookName(): string;
    getActivationMode(): string;
    helpers: IRequestHelperFunctions;
    [key: string]: any;
  }

  export interface IWebhookFunctions {
    getBodyData(): IDataObject;
    getHeaderData(): IDataObject;
    getNodeParameter(parameterName: string, fallbackValue?: any): any;
    getParamsData(): IDataObject;
    getQueryData(): IDataObject;
    getRequestObject(): any;
    getResponseObject(): any;
    getWebhookName(): string;
    getWorkflowStaticData(type: 'global' | 'node'): IDataObject;
    getCredentials<T extends object = ICredentialDataDecryptedObject>(
      type: string,
      itemIndex?: number,
    ): Promise<T>;
    getNode(): INode;
    helpers: IRequestHelperFunctions;
    [key: string]: any;
  }

  export interface IWebhookResponseData {
    workflowData?: INodeExecutionData[][];
    webhookResponse?: any;
    noWebhookResponse?: boolean;
  }

  export interface INodeType {
    description: INodeTypeDescription;
    execute?(this: IExecuteFunctions): Promise<INodeExecutionData[][] | null>;
    webhook?(this: IWebhookFunctions): Promise<IWebhookResponseData>;
    webhookMethods?: {
      [name in 'default' | 'setup' | string]?: {
        checkExists?(this: IHookFunctions): Promise<boolean>;
        create?(this: IHookFunctions): Promise<boolean>;
        delete?(this: IHookFunctions): Promise<boolean>;
      };
    };
    methods?: {
      loadOptions?: {
        [key: string]: (this: ILoadOptionsFunctions) => Promise<INodePropertyOptions[]>;
      };
      listSearch?: {
        [key: string]: (
          this: ILoadOptionsFunctions,
          filter?: string,
          paginationToken?: string,
        ) => Promise<any>;
      };
      credentialTest?: {
        [key: string]: (this: any, credential: any) => Promise<any>;
      };
      resourceMapping?: {
        [key: string]: (this: ILoadOptionsFunctions) => Promise<any>;
      };
    };
    [key: string]: any;
  }

  export class NodeOperationError extends Error {
    description?: string;
    context: IDataObject;
    constructor(
      node: INode,
      error: Error | string | JsonObject,
      options?: {
        message?: string;
        description?: string;
        runIndex?: number;
        itemIndex?: number;
        level?: 'warning' | 'error';
        [key: string]: any;
      },
    );
  }

  export class NodeApiError extends Error {
    description?: string | null;
    httpCode?: string | null;
    messages?: string[];
    context: IDataObject;
    constructor(
      node: INode,
      errorResponse: JsonObject | IDataObject | Error | any,
      options?: {
        message?: string;
        description?: string;
        httpCode?: string;
        parseXml?: boolean;
        runIndex?: number;
        itemIndex?: number;
        [key: string]: any;
      },
    );
  }
}
